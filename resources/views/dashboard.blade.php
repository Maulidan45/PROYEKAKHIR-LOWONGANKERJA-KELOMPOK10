@if ($jenisAkun === 'admin')
    @include('dashboard-admin')
@elseif ($jenisAkun === 'perusahaan')
    @include('dashboard-perusahaan')
@else
    @include('dashboard-user')
@endif
