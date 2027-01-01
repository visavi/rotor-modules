<ul class="nav nav-tabs mb-3">
    <li class="nav-item">
        <a class="nav-link{{ $active === 'consent' ? ' active' : '' }}" href="{{ route('privacy.admin.index') }}">{{ __('privacy::privacy.tab_consent') }}</a>
    </li>
    <li class="nav-item">
        <a class="nav-link{{ $active === 'policy' ? ' active' : '' }}" href="{{ route('privacy.admin.policy') }}">{{ __('privacy::privacy.tab_policy') }}</a>
    </li>
    <li class="nav-item">
        <a class="nav-link{{ $active === 'cookies' ? ' active' : '' }}" href="{{ route('privacy.admin.cookies') }}">{{ __('privacy::privacy.tab_cookies') }}</a>
    </li>
</ul>
