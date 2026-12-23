document.addEventListener('DOMContentLoaded', () => {
	const next = document.querySelector('.mihrab-next')
	if (next) {
		const at = Date.parse(next.dataset.next)
		const opened = Date.now()
		const tick = () => {
			const left = Math.ceil((at - Date.now()) / 1000)
			if (left <= 0) {
				// The next prayer has come: the page is read again, once, and not in a loop if a clock is wrong.
				if (Date.now() - opened > 30000) {
					window.location.reload()
				}
				return
			}
			const h = Math.floor(left / 3600)
			const m = Math.floor((left % 3600) / 60)
			const s = left % 60
			const two = (n) => String(n).padStart(2, '0')
			next.textContent = next.dataset.text.replace('{in}', h > 0 ? `${h}:${two(m)}:${two(s)}` : `${m}:${two(s)}`)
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
