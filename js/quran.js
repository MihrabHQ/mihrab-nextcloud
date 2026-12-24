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
	let state = JSON.parse(root.dataset.state)

	// How it stands with each: on the server, on its way, or waiting.
	const rows = new Map([...root.querySelectorAll('.mihrab-albums li')].map((row) => [row.dataset.id, row]))
	const show = (state) => {
		for (const [id, row] of rows) {
			const it = state[id]
			const chosen = row.querySelector('input').checked
			const text = row.querySelector('.mihrab-state')
			const bar = row.querySelector('progress')
			const under = Boolean(it) && !it.ready && chosen
			text.classList.toggle('mihrab-wrong', under && it.note !== '')
			text.textContent = it?.ready
				? (chosen ? t('mihrab', 'On this server') : t('mihrab', 'Already on this server'))
				: !under
					? ''
					: it.note || (it.done > 0 ? t('mihrab', 'Downloading: {n} of {all}', { n: it.done, all: it.of }) : t('mihrab', 'Waiting to be downloaded'))
			bar.hidden = !under
			bar.value = it?.done ?? 0
			row.querySelector('.mihrab-listen').hidden = !it?.ready
		}
	}
	// While the page is open it does the downloading, a few seconds at a time; the server goes on with it afterwards.
	let working = false
	const work = async () => {
		if (working) {
			return
		}
		working = true
		for (let wait = 0; ;) {
			const asked = Date.now()
			try {
				const { state: now, more } = await ask('POST', root.dataset.download, {})
				state = now
				show(state)
				if (!Object.values(state).some((it) => it.wanted && !it.ready)) {
					break
				}
				// What cannot go on now is looked at again now and then; what another turn is at, a little later.
				wait = more ? (Date.now() - asked < 1500 ? 3000 : 0) : 30000
			} catch {
				wait = 30000
			}
			await new Promise((resolve) => { setTimeout(resolve, wait) })
		}
		working = false
	}
	const tally = () => {
		const n = boxes.filter((box) => box.checked).length
		count.textContent = count.dataset.text.replace('{n}', n).replace('{all}', boxes.length)
	}
	for (const box of boxes) {
		box.addEventListener('change', () => {
			tally()
			show(state)
			saving = saving.then(async () => {
				try {
					state = (await ask('PUT', root.dataset.choose, { recitations: boxes.filter((b) => b.checked).map((b) => b.value) })).state
					show(state)
					say(said, t('mihrab', 'Saved. A player has a recitation when all of it is on this server.'))
					work()
				} catch (error) {
					box.checked = !box.checked
					tally()
					show(state)
					say(said, error.message, true)
				}
			})
		})
	}

	show(state)
	if (Object.values(state).some((it) => it.wanted && !it.ready)) {
		work()
	}

	// Finding one among many, however it is spelt.
	const plain = (text) => text.toLowerCase().normalize('NFD').replace(/\p{M}/gu, '').replace(/[ٱأإآ]/g, 'ا').replace(/ى/g, 'ي').replace(/ة/g, 'ه').replace(/[^\p{L}\p{N} ]/gu, '')
	document.getElementById('mihrab-filter')?.addEventListener('input', (event) => {
		const words = plain(event.target.value).split(' ').filter(Boolean)
		for (const row of rows.values()) {
			const text = plain(row.dataset.find)
			row.hidden = !words.every((word) => text.includes(word))
		}
	})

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

	// Reciters as playlists, or as artists.
	const playlists = document.getElementById('mihrab-playlists')
	playlists.addEventListener('change', async () => {
		const note = playlists.parentElement.querySelector('.mihrab-said')
		playlists.disabled = true
		try {
			await ask('PUT', root.dataset.players, { playlists: playlists.checked })
			say(note, t('mihrab', 'Saved. Sync or refresh the library in your player to see it.'))
		} catch (error) {
			playlists.checked = !playlists.checked
			say(note, error.message, true)
		}
		playlists.disabled = false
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
