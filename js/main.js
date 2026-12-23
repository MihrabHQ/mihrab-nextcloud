document.addEventListener('DOMContentLoaded', () => {
	const hero = document.querySelector('.mihrab-hero[data-count]')
	if (hero) {
		const { from, prayer, marks } = JSON.parse(hero.dataset.count)
		const second = hero.querySelector('.mihrab-count-mark')
		const done = hero.querySelector('.mihrab-rail-done')
		const opened = Date.now()
		const at = Date.parse(prayer.iso)
		const left = (until) => {
			const s = Math.max(0, Math.ceil((until - Date.now()) / 1000))
			const two = (n) => String(n).padStart(2, '0')
			const m = Math.floor(s / 60)
			return s >= 3600 ? `${Math.floor(m / 60)}:${two(m % 60)}:${two(s % 60)}` : `${m}:${two(s % 60)}`
		}
		const write = (element, text) => {
			if (element && element.textContent !== text) {
				element.textContent = text
			}
		}
		// Set here and not in the page: Nextcloud's security policy takes no styles written in it.
		for (const tick of hero.querySelectorAll('.mihrab-rail i')) {
			tick.style.insetInlineStart = `${tick.dataset.at * 100}%`
		}
		const tick = () => {
			if (Date.now() >= at) {
				// The prayer has come: the page is read again, once, and not in a loop if a clock is wrong.
				if (Date.now() - opened > 30000) {
					window.location.reload()
				}
				return
			}
			write(hero.querySelector('.mihrab-count-prayer .mihrab-left bdi'), left(at))
			// The first of sunrise, midnight and the last third that is still to come before the prayer.
			const mark = marks.find((m) => Date.parse(m.iso) > Date.now())
			second.hidden = !mark
			if (!mark) {
				hero.classList.replace('mihrab-dawn', 'mihrab-day') // the sun is up
			}
			if (mark) {
				write(second.querySelector('h3'), mark.label)
				write(second.querySelector('.mihrab-left bdi'), left(Date.parse(mark.iso)))
				const when = second.querySelector('.mihrab-at')
				write(when, when.dataset.text.replace('{time}', mark.time))
			}
			if (from && done) {
				const start = Date.parse(from.iso)
				done.setAttribute('width', String(Math.min(1, Math.max(0, (Date.now() - start) / (at - start)))))
			}
			for (const row of document.querySelectorAll('.mihrab-times li:not(.mihrab-passed)')) {
				row.classList.toggle('mihrab-passed', Date.parse(row.dataset.iso) <= Date.now())
			}
			setTimeout(tick, 1000 - (Date.now() % 1000))
		}
		tick()
	}

	const form = document.getElementById('mihrab-settings')
	const place = window.MihrabPlace(form.querySelector('.mihrab-place'))
	form.addEventListener('submit', async (event) => {
		event.preventDefault()
		const said = form.querySelector('.mihrab-said')
		const button = form.querySelector('[type="submit"]')
		said.classList.remove('mihrab-wrong')
		button.disabled = true
		try {
			await window.MihrabAsk('PUT', form.dataset.save, { place: place.get(), asr: form.asr.value, clock: form.clock.value })
			window.location.reload()
		} catch (error) {
			said.textContent = error.message
			said.classList.add('mihrab-wrong')
			button.disabled = false
		}
	})
})
