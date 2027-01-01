@use('Modules\Privacy\Support\CookieBanner')

@if ($mode !== CookieBanner::OFF)
    <div id="cookie-banner" class="fixed-bottom m-3 ms-auto p-3 bg-body border rounded shadow" style="width: calc(100% - 2rem); max-width: 420px" role="region" aria-label="{{ __('privacy::privacy.cookie_title') }}" hidden>
        <div class="mb-3">
            <span style="white-space: pre-line">{{ CookieBanner::text() }}</span>
            <a href="{{ route('privacy.policy') }}">{{ __('privacy::privacy.footer_link') }}</a>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if ($mode === CookieBanner::CHOICE)
                <button type="button" class="btn btn-sm btn-primary" data-cookie-answer="all">{{ __('privacy::privacy.cookie_accept') }}</button>
                <button type="button" class="btn btn-sm btn-secondary" data-cookie-answer="necessary">{{ __('privacy::privacy.cookie_necessary') }}</button>
            @else
                <button type="button" class="btn btn-sm btn-primary" data-cookie-answer="notice">{{ __('privacy::privacy.cookie_ok') }}</button>
            @endif
        </div>
    </div>
@endif

{{-- Скрипт нужен и при выключенной плашке: без него обёрнутые счётчики молча перестали бы работать --}}
<script type="module">
    const key = 'cookie_consent'
    const choice = @json($mode === CookieBanner::CHOICE);
    const banner = document.getElementById('cookie-banner')

    // localStorage может быть недоступен: тогда плашка просто покажется на следующей странице
    const read = () => {
        try { return localStorage.getItem(key) } catch { return null }
    }
    const save = value => {
        try { localStorage.setItem(key, value) } catch {}
    }

    // Содержимое <template> браузер не выполняет и не загружает, пока оно не попадёт в страницу
    const run = () => document.querySelectorAll('template[data-cookie-consent]').forEach(template => {
        // Вставленные скрипты грузятся вразнобой, а код счётчика может рассчитывать на порядок
        template.content.querySelectorAll('script[src]:not([async])').forEach(script => { script.async = false })
        template.replaceWith(template.content)
    })

    const answer = read()

    if (!choice || answer === 'all') {
        run()
    }

    if (banner) {
        // «Понятно» из режима уведомления — не согласие: после включения выбора спрашиваем заново
        banner.hidden = choice ? ['all', 'necessary'].includes(answer) : answer !== null

        banner.addEventListener('click', e => {
            const value = e.target.closest('[data-cookie-answer]')?.dataset.cookieAnswer
            if (!value) return

            const withdrawn = value === 'necessary' && read() === 'all'
            save(value)
            banner.hidden = true

            if (value === 'all') run()
            // Запущенный счётчик остановит только страница без него
            if (withdrawn) location.reload()
        })

        document.addEventListener('click', e => {
            if (!e.target.closest('[data-cookie-settings]')) return
            e.preventDefault()
            banner.hidden = false
            banner.querySelector('button').focus()
        })
    }
</script>
