/**
 * The place field: a search among the listed places, or coordinates typed as
 * "59.33, 18.07". `window.MihrabPlace(element, onChange)` gives the one chosen.
 */
(function() {
	const COORDINATES = /^\s*(-?\d{1,2}(?:\.\d+)?)\s*[,;\s]\s*(-?\d{1,3}(?:\.\d+)?)\s*$/

	window.MihrabAsk = async function(method, url, body) {
		const response = await fetch(url, {
			method,
			headers: {
				'Content-Type': 'application/json',
				Accept: 'application/json',
				requesttoken: document.head.dataset.requesttoken,
				'OCS-APIRequest': 'true',
			},
			body: body === undefined ? undefined : JSON.stringify(body),
		})
		const answer = await response.json().catch(() => ({}))
		if (!response.ok) {
			throw new Error(answer.error || answer.message || t('mihrab', 'Nextcloud did not take that (HTTP {status}).', { status: response.status }))
		}
		return answer
	}

	window.MihrabPlace = function(root, onChange) {
		const input = root.querySelector('input')
		const list = root.querySelector('.mihrab-found')
		const chosen = root.querySelector('.mihrab-chosen strong')
		const clear = root.querySelector('.mihrab-clear')
		let place = JSON.parse(root.dataset.place)
		let asked = 0
		let timer = null

		const country = (code) => {
			try {
				return new Intl.DisplayNames([document.documentElement.lang || 'en'], { type: 'region' }).of(code) || code
			} catch {
				return code
			}
		}
		const choose = (next) => {
			place = next
			chosen.textContent = next === null ? t('mihrab', 'none') : next.name + (next.country ? ', ' + country(next.country) : '')
			clear.hidden = next === null
			input.value = ''
			list.replaceChildren()
			onChange?.(place)
		}
		const say = (text) => {
			const item = document.createElement('li')
			item.textContent = text
			list.replaceChildren(item)
		}
		const offer = (places) => {
			list.replaceChildren(...places.map((p) => {
				const item = document.createElement('li')
				const button = document.createElement('button')
				const where = document.createElement('small')
				button.type = 'button'
				where.textContent = p.country ? ` ${country(p.country)}${p.authority ? ' · ' + p.authority : ''}` : ''
				button.append(p.name, where)
				button.addEventListener('click', () => {
					const { authority, ...kept } = p
					choose(kept)
				})
				item.append(button)
				return item
			}))
		}
		const search = async () => {
			const text = input.value.trim()
			const mine = ++asked
			const at = COORDINATES.exec(text)
			if (at) {
				offer([{ lat: Number(at[1]), lon: Number(at[2]), name: `${at[1]}, ${at[2]}` }])
				return
			}
			if (text.length < 2) {
				list.replaceChildren()
				return
			}
			try {
				const { places } = await window.MihrabAsk('GET', `${root.dataset.search}?q=${encodeURIComponent(text)}`)
				if (mine !== asked) {
					return
				}
				if (places.length > 0) {
					offer(places)
				} else {
					say(t('mihrab', 'No listed place has that name. Try the nearest city, or the latitude and longitude.'))
				}
			} catch (error) {
				if (mine === asked) {
					say(error.message)
				}
			}
		}
		input.addEventListener('input', () => {
			clearTimeout(timer)
			timer = setTimeout(search, 300)
		})
		// Enter looks now, and does not send the form with the old place.
		input.addEventListener('keydown', (event) => {
			if (event.key === 'Enter') {
				event.preventDefault()
				clearTimeout(timer)
				search()
			}
		})
		clear.addEventListener('click', () => choose(null))
		return { get: () => place }
	}
})()
