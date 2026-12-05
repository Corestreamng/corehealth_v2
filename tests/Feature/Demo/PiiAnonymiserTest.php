<?php

namespace Tests\Feature\Demo;

use App\Services\Demo\PiiAnonymiser;
use Tests\TestCase;

class PiiAnonymiserTest extends TestCase
{
    protected function anonymiser(): PiiAnonymiser
    {
        return new class () extends PiiAnonymiser {
            public function __construct()
            {
                parent::__construct();
                $this->names = ['kalu esther' => 'Eze Halima', 'esther kalu' => 'Halima Eze', 'kalu esther ada' => 'Eze Halima Joy'];
                $this->emails = ['real.person@gmail.com' => 'person7@example.com'];
                $this->keepPhones = ['08160876560'];
                $this->keepEmails = ['info@hospital.ng'];
            }
        };
    }

    public function test_full_names_are_replaced_in_any_case_and_order(): void
    {
        $a = $this->anonymiser();

        $this->assertSame('Patient: **Eze Halima **', $a->scrub('Patient: **Kalu Esther **'));
        $this->assertSame('Seen with Halima Eze today', $a->scrub('Seen with Esther Kalu today'));
        $this->assertSame('EZE HALIMA JOY admitted', $a->scrub('KALU ESTHER ADA admitted'));
        // A single matching word is not a name match
        $this->assertSame('Esther was here', $a->scrub('Esther was here'));
        // Words across a line break are not joined
        $this->assertSame("Kalu\nEsther", $a->scrub("Kalu\nEsther"));
    }

    public function test_phones_and_emails_are_replaced_except_published_ones(): void
    {
        $a = $this->anonymiser();

        $out = $a->scrub('Call 08031234567 or +2348031234567; hospital 08160876560; mail real.person@gmail.com, info@hospital.ng');
        $this->assertStringNotContainsString('8031234567', $out);
        $this->assertStringContainsString('08160876560', $out);
        $this->assertStringContainsString('person7@example.com', $out);
        $this->assertStringContainsString('info@hospital.ng', $out);
    }

    public function test_identity_keys_inside_json_are_rewritten(): void
    {
        $a = $this->anonymiser();

        $json = json_decode($a->scrub('{"surname":"Kalu","firstname":"Esther","phone_no":"08031234567","address":"5 Real Street","status":"1","note":"Kalu Esther called"}'), true);

        $this->assertNotSame('Kalu', $json['surname']);
        $this->assertNotSame('Esther', $json['firstname']);
        $this->assertStringStartsWith('0700', $json['phone_no']);
        $this->assertNotSame('5 Real Street', $json['address']);
        $this->assertSame('1', $json['status']);
        $this->assertSame('Eze Halima called', $json['note']);
    }

    public function test_unchanged_text_is_returned_as_is(): void
    {
        $a = $this->anonymiser();
        $raw = '{"a": 1,  "b": "x"}';

        $this->assertSame($raw, $a->scrub($raw));
        $this->assertSame('Paracetamol 500mg', $a->scrub('Paracetamol 500mg'));
    }

    public function test_second_run_keeps_fictional_values_but_not_names(): void
    {
        $a = $this->anonymiser();
        $raw = '{"phone_no":"07001234567","nin":"DEMO0000012","email":"person5@example.com","name":"file-12.pdf","next_of_kin_name":"Ibrahim Musa"}';
        $json = json_decode($a->scrub($raw), true);

        $this->assertSame('07001234567', $json['phone_no']);
        $this->assertSame('DEMO0000012', $json['nin']);
        $this->assertSame('person5@example.com', $json['email']);
        $this->assertSame('file-12.pdf', $json['name']);
        $this->assertNotSame('Ibrahim Musa', $json['next_of_kin_name'], 'A name that looks fictional may be real: it is still replaced');
    }

    public function test_upload_names_become_neutral(): void
    {
        $this->assertSame('old-record-12.pdf', PiiAnonymiser::neutralFile('old-record', 12, '1665651892-kalu-esther-c.-02173.PDF'));
        $this->assertSame('file-3', PiiAnonymiser::neutralFile('file', 3, 'Kalu Esther scan'));

        $json = json_decode($this->anonymiser()->scrub('[{"name":"Kalu Esther scan.pdf","path":"lab_results/abc123.pdf","size":10,"type":"application/pdf"}]'), true);

        $this->assertMatchesRegularExpression('/^file-\d+\.pdf$/', $json[0]['name']);
        $this->assertSame('lab_results/abc123.pdf', $json[0]['path'], 'The stored path still finds the file');

        $double = json_encode('[{"name":"WhatsApp Image 2025-12-21 at 3.00.46 PM.jpeg","path":"imaging/x.jpeg"}]');
        $inner = json_decode(json_decode($this->anonymiser()->scrub($double), true), true);
        $this->assertMatchesRegularExpression('/^file-\d+\.jpeg$/', $inner[0]['name'], 'Double-encoded attachment lists are scrubbed too');
        $this->assertSame('imaging/x.jpeg', $inner[0]['path']);
    }

    public function test_uploaded_record_and_photo_names_are_rewritten_in_the_database(): void
    {
        $user = \App\Models\User::factory()->create(['old_records' => '1665651892-kalu-esther.pdf', 'filename' => '1698825420-kalu-esther.jpg']);

        $this->anonymiser()->uploads();

        $user->refresh();
        $this->assertSame('old-record-' . $user->id . '.pdf', $user->old_records);
        $this->assertSame('avatar.png', $user->filename);
    }

    public function test_command_is_refused_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('pii:anonymise', ['--force' => true])
            ->expectsOutput('Refused: APP_ENV is production. This command is for development, test and demo copies.')
            ->assertExitCode(1);
    }
}
