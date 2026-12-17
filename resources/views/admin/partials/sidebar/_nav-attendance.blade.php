{{-- ========================================
     ATTENDANCE TERMINAL (shared kiosk & HR access)
     ======================================== --}}
@hasanyrole('ATTENDANCE|HR MANAGER|ADMIN|SUPERADMIN')
<li class="ch-sidebar-section-header pt-2 pb-1">
    <span class="nav-item-head">Attendance</span>
</li>
<li class="nav-item {{ request()->routeIs('hr.attendance.terminal') ? 'active' : '' }}">
    <a class="nav-link {{ request()->routeIs('hr.attendance.terminal') ? 'active' : '' }}" href="{{ route('hr.attendance.terminal') }}" id="sidebar-attendance-terminal">
        <i class="mdi mdi-fingerprint menu-icon"></i>
        <span class="menu-title">Attendance Terminal</span>
    </a>
</li>
@endhasanyrole
