document.addEventListener('DOMContentLoaded', () => {
	const root = document.getElementById('mihrab-admin')
	if (!root) {
		return
	}
	const status = document.getElementById('mihrab-status')
	const server = document.getElementById('mihrab-server')
	const said = root.querySelector('.mihrab-said')

	const show = (text, wrong) => {
		status.textContent = text
		status.classList.toggle('mihrab-off', wrong)
		status.classList.toggle('mihrab-on', !wrong)
	}
	const on = (id, waiting, act) => {
		const button = document.getElementById(id)
		button?.addEventListener('click', async () => {
			button.disabled = true
			show(waiting, false)
			try {
				await act()
			} catch (error) {
				show(error.message, true)
			}
			button.disabled = false
		})
	}
	const connect = async (url) => {
		const answer = await window.MihrabAsk('PUT', root.dataset.connect, { url })
		if (!answer.connected) {
			throw new Error(answer.error)
		}
		window.location.reload()
	}

	on('mihrab-connect', t('mihrab', 'Connecting …'), () => connect(server.value))
	on('mihrab-find', t('mihrab', 'Looking …'), async () => {
		const { url } = await window.MihrabAsk('POST', root.dataset.find)
		server.value = url
		await connect(url)
	})
	on('mihrab-program', t('mihrab', 'Connecting …'), () => connect(''))
	on('mihrab-install', t('mihrab', 'Downloading. This can take some minutes …'), async () => {
		const answer = await window.MihrabAsk('POST', root.dataset.install)
		if (!answer.connected) {
			throw new Error(answer.error)
		}
		window.location.reload()
	})

	const save = async (url, body) => {
		said.classList.remove('mihrab-wrong')
		try {
			await window.MihrabAsk('PUT', url, body)
			said.textContent = t('mihrab', 'Saved.')
		} catch (error) {
			said.textContent = error.message
			said.classList.add('mihrab-wrong')
		}
	}
	document.getElementById('mihrab-sync')?.addEventListener('change', (event) => save(root.dataset.sync, { on: event.target.checked }))
	document.getElementById('mihrab-space').addEventListener('change', (event) => save(root.dataset.space, { gigabytes: Number(event.target.value) }))
	document.getElementById('mihrab-clear')?.addEventListener('click', async (event) => {
		const button = event.target
		button.disabled = true
		try {
			await window.MihrabAsk('DELETE', root.dataset.clear)
			window.location.reload()
		} catch (error) {
			said.textContent = error.message
			said.classList.add('mihrab-wrong')
			button.disabled = false
		}
	})
	window.MihrabPlace(root.querySelector('.mihrab-place'), (place) => save(root.dataset.place, { place }))
})
