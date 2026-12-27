(() => {
    const element = document.getElementById('js-new-year-config')

    if (!element) {
        return
    }

    const config = JSON.parse(element.textContent)
    const has = (effect) => config.effects.includes(effect)
    const root = document.documentElement
    const reduced = matchMedia('(prefers-reduced-motion: reduce)')

    // Хранилище может быть запрещено настройками браузера: тогда выбор живёт до перехода
    const storage = {
        get(key) {
            try {
                return localStorage.getItem(key)
            } catch {
                return null
            }
        },
        set(key, value) {
            try {
                localStorage.setItem(key, value)
                return true
            } catch {
                return false
            }
        },
    }

    let enabled = storage.get('newYearOff') !== '1'

    const canAnimate = () => enabled && !reduced.matches

    /* Холст */

    function createCanvas() {
        const canvas = document.createElement('canvas')
        const context = canvas.getContext('2d')

        canvas.className = 'ny-canvas'
        canvas.setAttribute('aria-hidden', 'true')
        document.body.append(canvas)

        const view = { canvas, context, width: 0, height: 0 }

        const resize = () => {
            const ratio = Math.min(window.devicePixelRatio || 1, 2)
            view.width = window.innerWidth
            view.height = window.innerHeight
            canvas.width = view.width * ratio
            canvas.height = view.height * ratio
            canvas.style.width = `${view.width}px`
            canvas.style.height = `${view.height}px`
            context.setTransform(ratio, 0, 0, ratio, 0, 0)
        }

        resize()
        window.addEventListener('resize', resize)

        view.remove = () => {
            window.removeEventListener('resize', resize)
            canvas.remove()
        }

        return view
    }

    /* Снег */

    let stopSnow = null

    function startSnow() {
        const view = createCanvas()
        const count = Math.min(55, Math.round(view.width / 22))
        const flakes = Array.from({ length: count }, () => ({
            x: Math.random() * view.width,
            y: Math.random() * view.height,
            radius: 0.8 + Math.random() * 1.9,
            speed: 20 + Math.random() * 40,
            phase: Math.random() * Math.PI * 2,
        }))

        let frame = 0
        let previous = performance.now()

        const draw = (time) => {
            // После возврата на вкладку снег продолжается, а не прыгает
            const delta = Math.min((time - previous) / 1000, 0.1)
            const { context, width, height } = view
            previous = time

            context.clearRect(0, 0, width, height)
            // Белый снег на светлой теме не виден
            context.fillStyle = root.dataset.bsTheme === 'dark' ? 'rgba(255, 255, 255, .85)' : 'rgba(150, 185, 220, .8)'
            context.beginPath()

            for (const flake of flakes) {
                flake.y += flake.speed * delta
                flake.phase += delta

                if (flake.y > height + flake.radius) {
                    flake.y = -flake.radius
                    flake.x = Math.random() * width
                }

                const x = flake.x + Math.sin(flake.phase) * 12
                context.moveTo(x + flake.radius, flake.y)
                context.arc(x, flake.y, flake.radius, 0, Math.PI * 2)
            }

            context.fill()
            frame = requestAnimationFrame(draw)
        }

        frame = requestAnimationFrame(draw)

        return () => {
            cancelAnimationFrame(frame)
            view.remove()
        }
    }

    /* Салют */

    let stopFireworks = null

    function startFireworks() {
        const view = createCanvas()
        const colors = ['#ff4d50', '#ffcf33', '#3ddc6b', '#5aa0ff', '#e07bff']
        const duration = 7000
        const started = performance.now()

        let sparks = []
        let nextBurst = started
        let previous = started
        let frame = 0

        const stop = () => {
            cancelAnimationFrame(frame)
            view.remove()
            stopFireworks = null
        }

        const draw = (time) => {
            const delta = Math.min((time - previous) / 1000, 0.1)
            const { context, width, height } = view
            previous = time

            if (time >= nextBurst && time - started < duration - 1500) {
                const x = width * (0.15 + Math.random() * 0.7)
                const y = height * (0.15 + Math.random() * 0.35)
                const color = colors[Math.floor(Math.random() * colors.length)]

                for (let i = 0; i < 60; i++) {
                    const angle = Math.random() * Math.PI * 2
                    const speed = 40 + Math.random() * 180
                    sparks.push({ x, y, color, vx: Math.cos(angle) * speed, vy: Math.sin(angle) * speed, life: 1 })
                }

                nextBurst = time + 450
            }

            context.clearRect(0, 0, width, height)

            for (const spark of sparks) {
                spark.x += spark.vx * delta
                spark.y += spark.vy * delta
                spark.vy += 90 * delta
                spark.life -= delta * 0.75

                if (spark.life > 0) {
                    context.globalAlpha = spark.life
                    context.fillStyle = spark.color
                    context.fillRect(spark.x - 1.5, spark.y - 1.5, 3, 3)
                }
            }

            context.globalAlpha = 1
            sparks = sparks.filter((spark) => spark.life > 0)

            if (time - started > duration) {
                stop()
            } else {
                frame = requestAnimationFrame(draw)
            }
        }

        frame = requestAnimationFrame(draw)

        return stop
    }

    function celebrate() {
        const now = new Date()

        if (!has('fireworks') || !canAnimate() || now.getMonth() !== 0 || stopFireworks) {
            return
        }

        const year = String(now.getFullYear())

        // Не запомнили показ — не показываем: иначе салют был бы на каждой странице
        if (storage.get('newYearFireworks') === year || !storage.set('newYearFireworks', year)) {
            return
        }

        stopFireworks = startFireworks()
    }

    /* Кнопка выключения */

    const toggles = document.querySelectorAll('[data-new-year-toggle]')

    function applyState() {
        root.classList.toggle('ny-on', canAnimate())
        toggles.forEach((toggle) => toggle.setAttribute('aria-pressed', String(enabled)))

        if (has('snow') && canAnimate()) {
            stopSnow ??= startSnow()
        } else {
            stopSnow?.()
            stopSnow = null
        }

        if (!canAnimate()) {
            stopFireworks?.()
        }
    }

    toggles.forEach((toggle) => toggle.addEventListener('click', (event) => {
        event.preventDefault()
        enabled = !enabled
        storage.set('newYearOff', enabled ? '0' : '1')
        applyState()
    }))

    reduced.addEventListener('change', applyState)

    /* Шапки */

    function createHat(name) {
        const hat = document.createElement('span')
        hat.className = `ny-hat ny-hat-${name}`
        hat.setAttribute('aria-hidden', 'true')

        return hat
    }

    function decorateLogo() {
        const logo = document.querySelector('.app-header__logo, .site-logo, .paper-title, .cs > a, .logo > a')

        if (!logo) {
            return
        }

        if (logo.querySelector('img')) {
            logo.classList.add('ny-logo', 'ny-logo-image')
            logo.append(createHat('santa'))
            return
        }

        const text = logo.textContent.trim()

        if (!text) {
            return
        }

        // Шапка держится за первую букву: название бывает и по центру
        const rtl = /^[\u0590-\u08FF]/.test(text)
        // Арабские буквы слитные: слово остаётся целым, шапка садится на его правый край
        const [first, ...rest] = rtl ? [text] : Array.from(text)
        const letter = document.createElement('span')
        letter.className = rtl ? 'ny-logo ny-logo-rtl' : 'ny-logo'
        letter.append(first, createHat('santa'))
        // bdi держит порядок букв, когда страница идёт справа налево
        const title = document.createElement('bdi')
        title.append(letter, rest.join(''))
        logo.setAttribute('aria-label', text)
        logo.replaceChildren(title)
    }

    // Логин из адреса анкеты /users/логин
    function loginFrom(link) {
        const match = link?.pathname.match(/\/users\/([^/]+)$/)

        return match ? decodeURIComponent(match[1]).toLowerCase() : null
    }

    function loginOf(avatar) {
        const link = avatar.closest('a')

        if (link) {
            return loginFrom(link)
        }

        // Свой аватар в боковом меню и аватар комментария ссылкой не обёрнуты
        if (avatar.closest('.app-sidebar')) {
            return config.login
        }

        return loginFrom(avatar.closest('.comment-item')?.querySelector('.comment-header a'))
    }

    function decorateAvatars() {
        document.querySelectorAll('.avatar-default:not([data-new-year])').forEach((avatar) => {
            avatar.dataset.newYear = ''

            // На самых мелких вместо шапки было бы пятно
            if (avatar.closest('.avatar-micro')) {
                return
            }

            const login = loginOf(avatar)
            const name = login && Object.hasOwn(config.hats, login) ? config.hats[login] : 'santa'

            if (name === 'none') {
                return
            }

            const wrapper = document.createElement('span')
            wrapper.className = 'ny-avatar'
            avatar.replaceWith(wrapper)
            wrapper.append(avatar, createHat(name))
        })
    }

    /* Гирлянда и сугроб */

    function attach(selectors, className) {
        // Первый видимый: у темы Fresh второй ряд меню на телефоне скрыт
        const host = selectors
            .map((selector) => document.querySelector(selector))
            .find((element) => element?.getClientRects().length)

        if (!host) {
            return
        }

        // Закреплённой шапке position не меняем
        if (getComputedStyle(host).position === 'static') {
            host.classList.add('ny-host')
        }

        const decoration = document.createElement('div')
        decoration.className = className
        decoration.setAttribute('aria-hidden', 'true')
        host.append(decoration)

        return host
    }

    /* Отсчёт по часам посетителя */

    function startCountdown(block) {
        const now = new Date()
        const pad = (value) => String(value).padStart(2, '0')

        // В первой половине года праздник уже наступил
        const year = now.getMonth() < 6 ? now.getFullYear() : now.getFullYear() + 1
        const target = new Date(year, 0, 1).getTime()

        const tick = () => {
            const left = Math.ceil((target - Date.now()) / 1000)

            if (left <= 0) {
                block.textContent = `🎄 ${config.texts.greeting.replace(':year', year)} 🎉`
                block.hidden = false
                celebrate()
                return
            }

            const days = Math.floor(left / 86400)
            const time = [Math.floor(left / 3600) % 24, Math.floor(left / 60) % 60, left % 60].map(pad).join(':')
            block.textContent = `🎄 ${config.texts.left}: ${days ? `${days} ${config.texts.days} ` : ''}${time}`
            block.hidden = false
            setTimeout(tick, 1000)
        }

        tick()
    }

    /* Запуск */

    applyState()

    if (has('logo')) {
        decorateLogo()
    }

    if (has('avatars')) {
        decorateAvatars()

        // Комментарии и сообщения подгружаются без перезагрузки страницы
        new MutationObserver((records) => {
            if (records.some((record) => Array.from(record.addedNodes).some((node) => node.nodeType === Node.ELEMENT_NODE))) {
                decorateAvatars()
            }
        }).observe(document.body, { childList: true, subtree: true })
    }

    if (has('garland')) {
        attach(['.app-topnav', '.app-header', '.site-header', '.cs + .menu', '.backgr_top'], 'ny-garland')
    }

    if (has('snowdrift')) {
        attach(['body'], 'ny-snowdrift')?.classList.add('ny-snowdrift-host')
    }

    const countdown = document.querySelector('[data-new-year-countdown]')

    if (countdown) {
        startCountdown(countdown)
    }

    celebrate()
})()
