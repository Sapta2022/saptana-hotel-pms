<div class="toolbar" style="margin-bottom:10px">
    <a class="btn sm {{ request()->routeIs('admin.hr.index') ? '' : 'ghost' }}" href="{{ route('admin.hr.index') }}">Today</a>
    <a class="btn sm {{ request()->routeIs('admin.hr.roster') ? '' : 'ghost' }}" href="{{ route('admin.hr.roster') }}">Roster</a>
    <a class="btn sm {{ request()->routeIs('admin.hr.attendance') ? '' : 'ghost' }}" href="{{ route('admin.hr.attendance') }}">Attendance</a>
    <a class="btn sm {{ request()->routeIs('admin.hr.leave') ? '' : 'ghost' }}" href="{{ route('admin.hr.leave') }}">Leave</a>
    <a class="btn sm ghost" href="{{ route('admin.payroll.index') }}">Payroll</a>
    <a class="btn sm ghost" href="{{ route('admin.resource.index', 'users') }}">Staff logins &amp; salaries</a>
</div>
