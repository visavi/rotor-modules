{{-- Первый текст политики: устроен как _template, дальше владелец правит его в админке --}}
<p>{{ __('privacy::privacy.policy_intro', ['site' => $site, 'url' => $url, 'operator' => __('privacy::privacy.operator_placeholder', [], $locale)], $locale) }}</p>
@foreach (['visitors', 'users', 'cookies', 'purposes', 'basis', 'actions'] as $part)
<p></p>
<p><strong>{{ __('privacy::privacy.policy_' . $part . '_title', [], $locale) }}</strong><br>{{ __('privacy::privacy.policy_' . $part, [], $locale) }}</p>
@endforeach
<p></p>
<p><strong>{{ __('privacy::privacy.policy_services_title', [], $locale) }}</strong><br>{{ __('privacy::privacy.policy_services', ['services' => __('privacy::privacy.services_placeholder', [], $locale)], $locale) }}</p>
<p></p>
<p><strong>{{ __('privacy::privacy.policy_term_title', [], $locale) }}</strong><br>{{ __('privacy::privacy.policy_term', [], $locale) }}</p>
<p></p>
<p><strong>{{ __('privacy::privacy.policy_rights_title', [], $locale) }}</strong><br>{{ __('privacy::privacy.policy_rights', ['contact' => __('privacy::privacy.contact_placeholder', [], $locale)], $locale) }}</p>
<p></p>
<p><strong>{{ __('privacy::privacy.policy_changes_title', [], $locale) }}</strong><br>{{ __('privacy::privacy.policy_changes', [], $locale) }}</p>
