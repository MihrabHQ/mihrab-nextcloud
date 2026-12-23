document.addEventListener('DOMContentLoaded', () => {
	const root = document.getElementById('mihrab-quran')
	const ask = window.MihrabAsk
	const say = (element, text, wrong) => {
		element.textContent = text
		element.classList.toggle('mihrab-wrong', Boolean(wrong))
	}

	// The recitations: kept as they are ticked, one save at a time and the last one last.
	const boxes = [...root.querySelectorAll('.mihrab-albums input')]
	const count = document.getElementById('mihrab-count')
	const said = root.querySelector('.mihrab-albums + .mihrab-said')
	let saving = Promise.resolve()
	const tally = () => {
		const n = boxes.filter((box) => box.checked).length
		count.textContent = count.dataset.text.replace('{n}', n).replace('{all}', boxes.length)
	}
	for (const box of boxes) {
		box.addEventListener('change', () => {
			tally()
			saving = saving.then(async () => {
				try {
					await ask('PUT', root.dataset.choose, { recitations: boxes.filter((b) => b.checked).map((b) => b.value) })
					say(said, t('mihrab', 'Saved. A player shows it the next time it looks.'))
				} catch (error) {
					box.checked = !box.checked
					tally()
					say(said, error.message, true)
				}
			})
		})
	}

	// Hearing a reciter: one at a time.
	const audio = new Audio()
	audio.preload = 'none'
	let playing = null
	const stop = () => {
		playing?.setAttribute('aria-pressed', 'false')
		playing?.classList.remove('mihrab-waiting')
		playing = null
	}
	audio.addEventListener('ended', stop)
	audio.addEventListener('playing', () => playing?.classList.remove('mihrab-waiting'))
	audio.addEventListener('error', () => {
		if (playing) {
			stop()
			say(said, t('mihrab', 'This recitation could not be played just now.'), true)
		}
	})
	for (const button of root.querySelectorAll('.mihrab-listen')) {
		button.addEventListener('click', () => {
			if (playing === button) {
				audio.pause()
				stop()
				return
			}
			stop()
			playing = button
			button.setAttribute('aria-pressed', 'true')
			button.classList.add('mihrab-waiting')
			audio.src = button.dataset.src
			audio.play().catch(() => {}) // told by 'error', or it was stopped again
		})
	}

	root.addEventListener('click', async (event) => {
		const button = event.target.closest('.mihrab-copy')
		if (!button) {
			return
		}
		const code = button.previousElementSibling
		try {
			await navigator.clipboard.writeText(button.dataset.copy)
			const was = button.textContent
			button.textContent = t('mihrab', 'Copied')
			setTimeout(() => { button.textContent = was }, 1500)
		} catch {
			// No clipboard without HTTPS: marked, to be copied by hand.
			window.getSelection().selectAllChildren(code)
		}
	})

	// The keys.
	const form = root.querySelector('.mihrab-new-key')
	const name = form.querySelector('input')
	const made = root.querySelector('.mihrab-made')
	const list = root.querySelector('.mihrab-keys')
	form.addEventListener('submit', async (event) => {
		event.preventDefault()
		const button = form.querySelector('button')
		const note = form.querySelector('.mihrab-said')
		button.disabled = true
		say(note, '')
		try {
			const { key, keys } = await ask('POST', root.dataset.keys, { name: name.value })
			made.querySelector('code').textContent = key
			made.querySelector('.mihrab-copy').dataset.copy = key
			made.hidden = false
			const row = root.querySelector('template').content.firstElementChild.cloneNode(true)
			row.dataset.id = keys[keys.length - 1].id
			row.querySelector('strong').textContent = keys[keys.length - 1].name
			row.querySelector('small').textContent = list.dataset.made
			list.append(row)
			name.value = ''
		} catch (error) {
			say(note, error.message, true)
		}
		button.disabled = false
	})
	list.addEventListener('click', async (event) => {
		const button = event.target.closest('.mihrab-delete')
		if (!button) {
			return
		}
		if (!button.dataset.sure) {
			// Asked for twice, since the player it is in stops at once.
			const was = button.textContent
			button.dataset.sure = '1'
			button.textContent = t('mihrab', 'Delete? Its player stops working')
			setTimeout(() => {
				delete button.dataset.sure
				button.textContent = was
			}, 4000)
			return
		}
		const row = button.closest('li')
		try {
			await ask('DELETE', `${root.dataset.keys}/${row.dataset.id}`)
			row.remove()
			made.hidden = true
		} catch (error) {
			say(form.querySelector('.mihrab-said'), error.message, true)
		}
	})
})
