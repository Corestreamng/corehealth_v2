<?php

namespace Tests\Feature\Demo;

use App\Models\ApplicationStatu;
use App\Models\Patient;
use App\Models\User;
use App\Services\Demo\DemoMode;
use App\Services\Demo\DemoPiiMasker;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Public demo logins, PII masking and the nightly reset: on for a non-branded install only,
 * never on a branded (facility) install.
 */
class DemoModeTest extends TestCase
{
    protected function branded(bool $branded): void
    {
        ApplicationStatu::first()->forceFill(['show_branded_homepage' => $branded])->save();
        Cache::forget('app_settings');
        appsettings(null, true);
    }

    public function test_every_sidebar_role_has_one_demo_account(): void
    {
        $sidebar = collect(glob(resource_path('views/admin/partials/sidebar/*.blade.php')))->map(fn ($f) => file_get_contents($f))->implode("\n");
        $accounts = DemoMode::accounts();

        $this->assertNotEmpty(DemoMode::password());
        $this->assertSame(count($accounts), collect($accounts)->pluck('role')->unique()->count(), 'One account per role');
        $this->assertSame(count($accounts), collect($accounts)->pluck('key')->unique()->count());
        foreach ($accounts as $account) {
            $this->assertMatchesRegularExpression('/[\'|]' . preg_quote($account['role'], '/') . '[\'|]/', $sidebar, $account['role'] . ' is a sidebar role');
            $this->assertMatchesRegularExpression('/^[a-z]+$/', $account['key']);
            $this->assertStringEndsWith('@demo.corestream.ng', $account['email']);
        }
        foreach (['SUPERADMIN', 'ADMIN', 'DOCTOR', 'NURSE', 'RECEPTIONIST', 'PHARMACIST', 'LAB SCIENTIST', 'RADIOLOGIST', 'BILLER', 'ACCOUNTS', 'HMO Executive', 'STORE', 'MATERNITY', 'SURGERY', 'MORGUE', 'HR MANAGER', 'AUDIT'] as $role) {
            $this->assertContains($role, collect($accounts)->pluck('role')->all());
        }
    }

    public function test_branded_installs_have_no_demo_at_all(): void
    {
        $this->branded(true);
        $this->assertFalse(DemoMode::active());

        $this->post('/demo/login/doctor')->assertNotFound();
        $this->get('/demo-accounts.json')->assertNotFound();
        $this->assertStringNotContainsString('demo-logins', $this->get('/login')->getContent());

        // Typed demo credentials do not create anything
        $this->post('/login', ['email' => 'doctor@demo.corestream.ng', 'password' => DemoMode::password()]);
        $this->assertGuest();
        if (!User::where('email', 'doctor@demo.corestream.ng')->exists()) {
            $this->assertDatabaseMissing('users', ['email' => 'doctor@demo.corestream.ng']);
        }

        $this->postJson('/api/mobile/staff/login', ['email' => 'nurse@demo.corestream.ng', 'password' => DemoMode::password()])->assertStatus(401);

        // Nothing is masked
        $user = User::where('is_admin', '!=', 19)->whereNotNull('surname')->first();
        if ($user) {
            $this->assertSame(DB::table('users')->where('id', $user->id)->value('surname'), User::find($user->id)->surname);
        }

        Artisan::call('demo:refresh');
        $this->assertStringContainsString('not a demo', Artisan::output());
        $this->assertSame(1, Artisan::call('demo:snapshot', ['--force' => true]));
    }

    public function test_one_tap_demo_login_creates_the_account_with_its_role(): void
    {
        $this->branded(false);

        $login = $this->get('/login')->assertOk()->getContent();
        $this->assertStringContainsString('id="demo-logins"', $login);
        $this->assertStringContainsString('doctor@demo.corestream.ng', $login);
        $this->assertStringContainsString(route('demo.login', 'superadmin'), $login);

        $this->post('/demo/login/doctor')->assertRedirect();
        $this->assertAuthenticated();
        $user = auth()->user();
        $this->assertSame('doctor@demo.corestream.ng', $user->email);
        $this->assertSame(['DOCTOR'], $user->getRoleNames()->all());
        $this->assertSame(1, (int) $user->status);

        // A demo visitor changed the role and password: the next demo login puts them back
        $user->syncRoles(['NURSE']);
        $user->forceFill(['password' => bcrypt('changed-by-visitor'), 'status' => 0])->save();
        auth()->logout();
        $this->post('/demo/login/doctor')->assertRedirect();
        $this->assertSame(['DOCTOR'], auth()->user()->fresh()->getRoleNames()->all());

        auth()->logout();
        $this->post('/demo/login/nosuchrole')->assertNotFound();
    }

    public function test_typed_demo_credentials_work_on_the_web_and_in_the_staff_app(): void
    {
        $this->branded(false);

        $this->post('/login', ['email' => 'nurse@demo.corestream.ng', 'password' => DemoMode::password()])->assertRedirect();
        $this->assertAuthenticated();
        $this->assertTrue(auth()->user()->hasRole('NURSE'));
        auth()->logout();

        $this->post('/login', ['email' => 'nurse@demo.corestream.ng', 'password' => 'wrong']);
        $this->assertGuest();

        $response = $this->postJson('/api/mobile/staff/login', ['email' => 'pharmacy@demo.corestream.ng', 'password' => DemoMode::password()]);
        $this->assertContains($response->status(), [200, 201], $response->getContent());

        $json = $this->getJson('/demo-accounts.json')->assertOk()->json();
        $this->assertCount(count(DemoMode::accounts()), $json['accounts']);
        $this->assertSame(DemoMode::password(), $json['password']);
    }

    public function test_identities_are_masked_and_never_written_back(): void
    {
        $this->branded(false);
        DemoPiiMasker::register();

        $user = User::where('is_admin', 19)->whereNotNull('surname')->first();
        $patient = Patient::whereNotNull('phone_no')->where('phone_no', '!=', '')->first();
        if (!$user || !$patient) {
            $this->markTestSkipped('No patient data in the test database.');
        }

        $realSurname = DB::table('users')->where('id', $user->id)->value('surname');
        $masked = User::find($user->id);
        $this->assertSame(DemoPiiMasker::userValues(User::make()->setRawAttributes(['id' => $user->id, 'email' => 'x@y.z']))['surname'], $masked->surname);
        $this->assertSame($masked->surname, User::find($user->id)->surname, 'The same record always gets the same name');
        $this->assertFalse($masked->isDirty(), 'Masked values are not pending changes');

        // Saving another field keeps the real identity in the database
        $masked->updated_at = now();
        $masked->save();
        $this->assertSame($realSurname, DB::table('users')->where('id', $user->id)->value('surname'));

        $realPhone = DB::table('patients')->where('id', $patient->id)->value('phone_no');
        $this->assertStringStartsWith('0700', Patient::find($patient->id)->phone_no);
        Patient::find($patient->id)->save();
        $this->assertSame($realPhone, DB::table('patients')->where('id', $patient->id)->value('phone_no'));

        // Demo accounts keep their own names
        $demo = DemoMode::ensure(DemoMode::account('lab'));
        $this->assertSame('Labscientist', User::find($demo->id)->firstname);
    }

    public function test_numbers_in_pages_are_scrubbed_except_published_ones(): void
    {
        $out = DemoPiiMasker::scrubText('Call 08031234567 or +2348160876560, file 12345678901, ref INV-08031234567', ['+2348160876560']);
        $this->assertStringNotContainsString('08031234567 or', $out);
        $this->assertStringContainsString('+2348160876560', $out, 'Published numbers stay');
        $this->assertStringContainsString('12345678901', $out);
        $this->assertStringContainsString('INV-08031234567', $out, 'Codes that merely contain digits stay');
    }

    public function test_demo_accounts_cannot_take_the_install_out_of_demo_mode(): void
    {
        $this->branded(false);
        $admin = DemoMode::ensure(DemoMode::account('superadmin'));

        $response = $this->actingAs($admin)->put(route('hospital-config.update'), [
            'site_name' => appsettings()->site_name ?? 'CoreHealth Demo',
            'show_branded_homepage' => '1',
        ]);
        $this->assertContains($response->getStatusCode(), [200, 302]);
        $this->assertFalse((bool) ApplicationStatu::first()->fresh()->show_branded_homepage, 'Still the demo');
    }
}
