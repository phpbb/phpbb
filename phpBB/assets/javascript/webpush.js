/* global phpbb */

function PhpbbWebpush() {
	'use strict';

	/** @type {string} URL to service worker */
	let serviceWorkerUrl = '';

	/** @type {string} URL to subscribe to push */
	let subscribeUrl = '';

	/** @type {string} URL to unsubscribe from push */
	let unsubscribeUrl = '';

	/** @type {string} URL to send a test notification */
	let testUrl = '';

	/** @type { {creationTime: number, formToken: string} } Form tokens */
	this.formTokens = {
		creationTime: 0,
		formToken: '',
	};

	/** @type {{endpoint: string, expirationTime: number}[]} Subscriptions */
	let subscriptions;

	/** @type {string} Title of an error message */
	let ajaxErrorTitle = '';

	/** @type {string} Fallback unsubscribe error message */
	let unsubscribeError = '';

	/** @type {string} VAPID public key */
	let vapidPublicKey = '';

	/** @type {NodeListOf<HTMLElement>} Subscribe buttons */
	let subscribeButtons;

	/** @type {NodeListOf<HTMLElement>} Unsubscribe buttons */
	let unsubscribeButtons;

	/** @type {HTMLButtonElement|null} Send test notification button (UCP only) */
	let testButton = null;

	/** @type {HTMLElement|null} Shown after a test was sent */
	let testSent = null;

	/** @type {HTMLElement|null} Shown when a test could not be sent */
	let testFailed = null;

	/** @type {HTMLButtonElement|null} Subscribe again button inside testFailed */
	let resubscribeButton = null;

	/** @type {boolean} Whether a test was sent since the page loaded */
	let testWasSent = false;

	/** @type {boolean} Whether a test request is running */
	let testBusy = false;

	/** @type {number} Time (ms) until which the next test cannot be sent */
	let testCooldownUntil = 0;

	/** @type {number} Countdown interval id */
	let testCooldownTimer = 0;

	/**
	 * Init function for phpBB Web Push
	 *
	 * @param {Object} options Init options
	 */
	this.init = function(options) {
		serviceWorkerUrl = options.serviceWorkerUrl;
		subscribeUrl = options.subscribeUrl;
		unsubscribeUrl = options.unsubscribeUrl;
		testUrl = options.testUrl || '';
		this.formTokens = options.formTokens;
		subscriptions = options.subscriptions;
		ajaxErrorTitle = options.ajaxErrorTitle;
		unsubscribeError = options.unsubscribeError;
		vapidPublicKey = options.vapidPublicKey;

		subscribeButtons = document.querySelectorAll('[data-webpush-action="subscribe"]');
		unsubscribeButtons = document.querySelectorAll('[data-webpush-action="unsubscribe"]');
		testButton = document.querySelector('#test_webpush');
		testSent = document.querySelector('#test_webpush_sent');
		testFailed = document.querySelector('#test_webpush_failed');
		resubscribeButton = document.querySelector('#resubscribe_webpush');

		// Service workers are only supported in secure context
		if (window.isSecureContext !== true) {
			setDisabledState();
			return;
		}

		if ('serviceWorker' in navigator && 'PushManager' in window) {
			navigator.serviceWorker.register(serviceWorkerUrl)
				.then(async() => {
					subscribeButtons.forEach(button => button.addEventListener('click', subscribeButtonHandler));
					unsubscribeButtons.forEach(button => button.addEventListener('click', unsubscribeButtonHandler));

					if (testButton && testUrl) {
						testButton.addEventListener('click', testButtonHandler);
					}

					if (resubscribeButton) {
						resubscribeButton.addEventListener('click', resubscribeButtonHandler);
					}

					await updateButtonState();
				})
				.catch(error => {
					console.info(error);
					// Service worker could not be registered
					setDisabledState();
				});
		} else {
			setDisabledState();
		}
	};

	/**
	 * If subscribing is disabled, hide the dropdown toggle and update the subscription button text
	 *
	 * @returns {void}
	 */
	function setDisabledState() {
		const notificationList = document.getElementById('notification-menu');
		const subscribeToggle = notificationList ? notificationList.querySelector('.webpush-subscribe') : null;

		if (subscribeToggle) {
			subscribeToggle.style.display = 'none';
		}

		subscribeButtons.forEach(button => {
			button.disabled = true;

			if (button.type === 'submit' || button.classList.contains('button')) {
				button.value = button.getAttribute('data-disabled-msg');
			}
		});
	}

	/**
	 * Update button state depending on the notification state
	 *
	 * @returns {Promise<void>}
	 */
	async function updateButtonState() {
		setSubscriptionState(false);

		if (Notification.permission !== 'granted') {
			return;
		}

		try {
			const registration = await navigator.serviceWorker.getRegistration(serviceWorkerUrl);
			if (typeof registration === 'undefined') {
				return;
			}

			const subscription = await registration.pushManager.getSubscription();
			if (!subscription) {
				return;
			}

			// A subscription this account does not own was made by another member on this browser.
			if (!subscriptions.some(stored => stored.endpoint === subscription.endpoint)) {
				return;
			}

			if (shouldRefreshSubscription(subscription)) {
				await refreshSubscription(registration, subscription);
				return;
			}

			setSubscriptionState(true);
		} catch (error) {
			console.error('Failed to update Web Push subscription state:', error);
		}
	}

	/**
	 * Check whether a subscription is valid
	 *
	 * @param {PushSubscription} subscription
	 * @returns {boolean}
	 */
	const isValidSubscription = subscription => {
		if (!subscription) {
			return false;
		}

		if (subscription.expirationTime && subscription.expirationTime <= Date.now()) {
			return false;
		}

		for (const curSubscription of subscriptions) {
			if (subscription.endpoint === curSubscription.endpoint) {
				return true;
			}
		}

		// Subscription is not in valid subscription list for user
		return false;
	};

	/**
	 * Check whether the current browser subscription uses the configured VAPID key
	 *
	 * @param {PushSubscription} subscription
	 * @returns {boolean}
	 */
	const hasCurrentVapidKey = subscription => {
		if (!subscription || !subscription.options || !subscription.options.applicationServerKey) {
			return true;
		}

		return uint8ArrayToUrlB64(new Uint8Array(subscription.options.applicationServerKey)) === vapidPublicKey;
	};

	/**
	 * Check whether a subscription should be recreated in the browser and backend
	 *
	 * @param {PushSubscription} subscription
	 * @returns {boolean}
	 */
	const shouldRefreshSubscription = subscription => !isValidSubscription(subscription) || !hasCurrentVapidKey(subscription);

	/**
	 * Remove a cached subscription entry
	 *
	 * @param {string} endpoint
	 */
	function removeStoredSubscription(endpoint) {
		if (!endpoint) {
			return;
		}

		subscriptions = subscriptions.filter(subscription => subscription.endpoint !== endpoint);
	}

	/**
	 * Update cached subscriptions with the newest server state
	 *
	 * @param {PushSubscription} subscription
	 * @param {string} previousEndpoint
	 */
	function storeSubscription(subscription, previousEndpoint = '') {
		removeStoredSubscription(previousEndpoint);
		removeStoredSubscription(subscription.endpoint);
		subscriptions.push({
			endpoint: subscription.endpoint,
			expirationTime: subscription.expirationTime || 0,
		});
	}

	/**
	 * Convert a PushSubscription to the payload expected by the backend
	 *
	 * @param {PushSubscription} subscription
	 * @param {string} previousEndpoint
	 * @returns {Object}
	 */
	function getSubscriptionPayload(subscription, previousEndpoint = '') {
		const payload = subscription.toJSON();
		if (previousEndpoint) {
			payload.previous_endpoint = previousEndpoint;
		}

		return payload;
	}

	/**
	 * Set subscription state for buttons
	 *
	 * @param {boolean} subscribed True if subscribed, false if not
	 */
	function setSubscriptionState(subscribed) {
		subscribeButtons.forEach(button => button.classList.toggle('hidden', subscribed));
		unsubscribeButtons.forEach(button => button.classList.toggle('hidden', !subscribed));

		if (testButton) {
			testButton.classList.toggle('hidden', !subscribed || !testUrl);

			if (!subscribed) {
				hideTestResult();
			}
		}
	}

	/**
	 * Hide the result of the last test notification
	 */
	function hideTestResult() {
		if (testSent) {
			testSent.classList.add('hidden');
		}

		if (testFailed) {
			testFailed.classList.add('hidden');
		}
	}

	/**
	 * Seconds left until the next test can be sent
	 *
	 * @returns {number}
	 */
	function getTestCooldown() {
		return Math.max(0, Math.ceil((testCooldownUntil - Date.now()) / 1000));
	}

	/**
	 * Format a countdown such as "in 12 seconds" in the board's language
	 *
	 * @param {number} seconds
	 * @returns {string}
	 */
	function formatCountdown(seconds) {
		try {
			const locale = document.documentElement.lang || undefined;
			return new Intl.RelativeTimeFormat(locale, { numeric: 'always' }).format(seconds, 'second');
		} catch {
			return seconds + ' s';
		}
	}

	/**
	 * Update label and disabled state of the test button: sending, counting down, or ready
	 */
	function updateTestButton() {
		const label = testButton.querySelector('[data-test-label]') || testButton;
		const cooldown = getTestCooldown();

		testButton.disabled = testBusy || cooldown > 0;
		testButton.setAttribute('aria-busy', testBusy ? 'true' : 'false');

		if (testBusy) {
			label.textContent = testButton.getAttribute('data-l-sending');
		} else if (cooldown > 0) {
			label.textContent = testButton.getAttribute('data-l-again-in').replace('%s', formatCountdown(cooldown));
		} else {
			label.textContent = testButton.getAttribute(testWasSent ? 'data-l-again' : 'data-l-test');
		}
	}

	/**
	 * Count down until the next test can be sent
	 *
	 * @param {number} seconds Seconds to wait, as returned by the server
	 */
	function startTestCooldown(seconds) {
		testCooldownUntil = Date.now() + (seconds * 1000);
		window.clearInterval(testCooldownTimer);

		testCooldownTimer = window.setInterval(() => {
			updateTestButton();

			if (getTestCooldown() === 0) {
				window.clearInterval(testCooldownTimer);
			}
		}, 1000);

		updateTestButton();
	}

	/**
	 * Show that the test notification was handed to the push service
	 */
	function showTestSent() {
		testWasSent = true;

		if (!testSent) {
			return;
		}

		const message = testSent.querySelector('[data-l-sent]');
		if (message) {
			const time = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
			message.textContent = message.getAttribute('data-l-sent').replace('%s', time);
		}

		testSent.classList.remove('hidden');
	}

	/**
	 * Show why the test notification could not be sent
	 *
	 * @param {string} message Message to show, falls back to the generic failure text
	 * @param {boolean} canResubscribe Offer to subscribe again (subscription is gone)
	 */
	function showTestFailed(message, canResubscribe) {
		if (!testFailed) {
			phpbb.alert(ajaxErrorTitle, message || testButton.getAttribute('data-l-failed'));
			return;
		}

		const messageElement = testFailed.querySelector('[data-test-message]');
		if (messageElement) {
			messageElement.textContent = message || testButton.getAttribute('data-l-failed');
		}

		if (resubscribeButton) {
			resubscribeButton.classList.toggle('hidden', !canResubscribe);
		}

		testFailed.classList.remove('hidden');
	}

	/**
	 * Handler for pushing the send test notification button
	 *
	 * @param {Event} event Click event
	 * @returns {Promise<void>}
	 */
	async function testButtonHandler(event) {
		event.preventDefault();

		const registration = await navigator.serviceWorker.getRegistration(serviceWorkerUrl);
		const subscription = registration ? await registration.pushManager.getSubscription() : null;
		if (!subscription) {
			setSubscriptionState(false);
			return;
		}

		hideTestResult();
		testBusy = true;
		updateTestButton();

		try {
			const response = await fetch(testUrl, {
				method: 'POST',
				headers: {
					'X-Requested-With': 'XMLHttpRequest',
				},
				body: getFormData({ endpoint: subscription.endpoint }),
			});

			let data = null;
			try {
				data = await response.json();
			} catch {
				// Ignore JSON parsing failures and fall back below.
			}

			if (data && data.form_tokens) {
				updateFormTokens(data.form_tokens);
			}

			if (data && data.retry_after > 0) {
				startTestCooldown(data.retry_after);
			}

			if (data && data.success) {
				showTestSent();
			} else if (data && data.status === 'wait') {
				// Another tab or an earlier page load sent a test: the countdown says enough
				testWasSent = true;
			} else {
				const expired = Boolean(data && data.status === 'expired');
				if (expired) {
					removeStoredSubscription(subscription.endpoint);
				}

				showTestFailed(data && data.message ? data.message : '', expired);
			}
		} catch (error) {
			console.error('Web Push test error:', error);
			showTestFailed('', false);
		} finally {
			testBusy = false;
			updateTestButton();
		}
	}

	/**
	 * Handler for the subscribe again button shown when a test found the subscription gone
	 *
	 * @param {Event} event Click event
	 * @returns {Promise<void>}
	 */
	async function resubscribeButtonHandler(event) {
		event.preventDefault();

		const registration = await navigator.serviceWorker.getRegistration(serviceWorkerUrl);
		if (typeof registration === 'undefined') {
			return;
		}

		resubscribeButton.disabled = true;

		try {
			const subscription = await registration.pushManager.getSubscription();
			await refreshSubscription(registration, subscription);
			hideTestResult();
		} catch (error) {
			phpbb.alert(ajaxErrorTitle, error.message || subscribeButtons[0].getAttribute('data-disabled-msg'));
		} finally {
			resubscribeButton.disabled = false;
		}
	}

	/**
	 * Persist a browser subscription to the backend
	 *
	 * @param {PushSubscription} subscription
	 * @param {string} previousEndpoint
	 * @returns {Promise<Object>}
	 */
	async function persistSubscription(subscription, previousEndpoint = '') {
		const loadingIndicator = phpbb.loadingIndicator();

		try {
			const response = await fetch(subscribeUrl, {
				method: 'POST',
				headers: {
					'X-Requested-With': 'XMLHttpRequest',
				},
				body: getFormData(getSubscriptionPayload(subscription, previousEndpoint)),
			});
			const data = await response.json();

			if (!data.success) {
				throw new Error(data.message);
			}

			handleSubscribe(data, subscription, previousEndpoint);
			return data;
		} finally {
			loadingIndicator.fadeOut(phpbb.alertTime);
		}
	}

	/**
	 * Create a fresh browser subscription and store it in the backend
	 *
	 * @param {ServiceWorkerRegistration} registration
	 * @param {PushSubscription|null} previousSubscription
	 * @returns {Promise<PushSubscription>}
	 */
	async function refreshSubscription(registration, previousSubscription = null) {
		const previousEndpoint = previousSubscription ? previousSubscription.endpoint : '';

		if (previousSubscription) {
			await previousSubscription.unsubscribe();
			removeStoredSubscription(previousEndpoint);
		}

		const newSubscription = await registration.pushManager.subscribe({
			userVisibleOnly: true,
			applicationServerKey: urlB64ToUint8Array(vapidPublicKey),
		});

		try {
			await persistSubscription(newSubscription, previousEndpoint);
			return newSubscription;
		} catch (error) {
			newSubscription.unsubscribe().catch(console.error);
			throw error;
		}
	}

	/**
	 * Handler for pushing subscribe button
	 *
	 * @param {Event} event Subscribe button push event
	 * @returns {Promise<void>}
	 */
	async function subscribeButtonHandler(event) {
		event.preventDefault();

		const button = event.currentTarget;
		subscribeButtons.forEach(control => {
			control.disabled = true;
			control.removeEventListener('click', subscribeButtonHandler);
		});

		try {
			// Prevent the user from clicking the subscribe button multiple times.
			const result = await Notification.requestPermission();
			if (result === 'denied') {
				phpbb.alert(button.getAttribute('data-l-err'), button.getAttribute('data-l-msg'));
				return;
			}

			const registration = await navigator.serviceWorker.getRegistration(serviceWorkerUrl);

			// We might already have a subscription that is unknown to this instance of phpBB.
			// Unsubscribe before trying to subscribe again.
			if (typeof registration === 'undefined') {
				throw new Error(button.getAttribute('data-disabled-msg'));
			}

			try {
				const subscribed = await registration.pushManager.getSubscription();
				await refreshSubscription(registration, subscribed);
			} catch (error) {
				phpbb.alert(ajaxErrorTitle, error.message || button.getAttribute('data-disabled-msg'));
			}
		} catch (error) {
			console.error('Push subscription error:', error);
			phpbb.alert(button.getAttribute('data-l-err'), error.message || button.getAttribute('data-disabled-msg'));
		} finally {
			subscribeButtons.forEach(control => {
				control.disabled = false;
				control.addEventListener('click', subscribeButtonHandler);
			});
		}
	}

	/**
	 * Handler for pushing unsubscribe button
	 *
	 * @param {Event} event Unsubscribe button push event
	 * @returns {Promise<void>}
	 */
	async function unsubscribeButtonHandler(event) {
		event.preventDefault();

		const registration = await navigator.serviceWorker.getRegistration(serviceWorkerUrl);
		if (typeof registration === 'undefined') {
			return;
		}

		const subscription = await registration.pushManager.getSubscription();
		if (!subscription) {
			setSubscriptionState(false);
			return;
		}

		const loadingIndicator = phpbb.loadingIndicator();
		fetch(unsubscribeUrl, {
			method: 'POST',
			headers: {
				'X-Requested-With': 'XMLHttpRequest',
			},
			body: getFormData({ endpoint: subscription.endpoint }),
		})
			.then(async(response) => {
				let data = null;
				try {
					data = await response.json();
				} catch {
					// Ignore JSON parsing failures and fall back below.
				}
				if (!response.ok || !data || !data.success) {
					throw new Error(data && data.message ? data.message : unsubscribeError);
				}

				const unsubscribed = await subscription.unsubscribe();

				if (unsubscribed) {
					removeStoredSubscription(subscription.endpoint);
					setSubscriptionState(false);
				}
			})
			.catch(error => {
				phpbb.alert(ajaxErrorTitle, error.message || error);
			})
			.finally(() => {
				loadingIndicator.fadeOut(phpbb.alertTime);
			});
	}

	/**
	 * Handle subscribe response
	 *
	 * @param {{success: boolean, form_tokens?: Object}} response Response from subscription endpoint
	 * @param {PushSubscription} subscription Browser subscription
	 * @param {string} previousEndpoint Previous endpoint for refreshed subscriptions
	 */
	function handleSubscribe(response, subscription, previousEndpoint = '') {
		if (response.success) {
			storeSubscription(subscription, previousEndpoint);
			setSubscriptionState(true);
			if ('form_tokens' in response) {
				updateFormTokens(response.form_tokens);
			}
		}
	}

	/**
	 * Get form data object including form tokens
	 *
	 * @param {Object} data Data to create form data from
	 * @returns {FormData} Form data
	 */
	function getFormData(data) {
		const formData = new FormData();
		formData.append('form_token', phpbb.webpush.formTokens.formToken);
		formData.append('creation_time', phpbb.webpush.formTokens.creationTime.toString());
		formData.append('data', JSON.stringify(data));

		return formData;
	}

	/**
	 * Update form tokens with supplied ones
	 *
	 * @param {{creation_time: number, form_token: string}} formTokens
	 */
	function updateFormTokens(formTokens) {
		phpbb.webpush.formTokens.creationTime = formTokens.creation_time;
		phpbb.webpush.formTokens.formToken = formTokens.form_token;
	}

	/**
	 * Convert a base64 string to Uint8Array
	 *
	 * @param {string} base64String
	 * @returns {Uint8Array}
	 */
	function urlB64ToUint8Array(base64String) {
		const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
		const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
		const rawData = window.atob(base64);
		const outputArray = new Uint8Array(rawData.length);
		for (let i = 0; i < rawData.length; ++i) {
			outputArray[i] = rawData.charCodeAt(i);
		}

		return outputArray;
	}

	/**
	 * Convert a Uint8Array to a URL-safe base64 string
	 *
	 * @param {Uint8Array} value
	 * @returns {string}
	 */
	function uint8ArrayToUrlB64(value) {
		let stringValue = '';
		for (let i = 0; i < value.length; i++) {
			stringValue += String.fromCharCode(value[i]);
		}

		return window.btoa(stringValue)
			.replace(/\+/g, '-')
			.replace(/\//g, '_')
			.replace(/=+$/u, '');
	}
}

function domReady(callBack) {
	'use strict';

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', callBack);
	} else {
		callBack();
	}
}

phpbb.webpush = new PhpbbWebpush();

domReady(() => {
	'use strict';

	/* global phpbbWebpushOptions */
	phpbb.webpush.init(phpbbWebpushOptions);
});
