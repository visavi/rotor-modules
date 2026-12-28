<div class="small text-muted mt-2">
    {!! __('privacy::privacy.social_notice', ['link' => '<a href="' . route('privacy.index') . '" target="_blank">' . e(__('privacy::privacy.accept_link')) . '</a>']) !!}<br>
    <a href="{{ route('privacy.policy') }}" target="_blank">{{ __('privacy::privacy.policy_title') }}</a>
</div>
