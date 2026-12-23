<?php

declare(strict_types=1);

namespace OCA\Mihrab\Listener;

use OCA\Mihrab\Service\Keys;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\User\Events\UserDeletedEvent;

/** @template-implements IEventListener<UserDeletedEvent> */
class UserDeletedListener implements IEventListener {
	public function __construct(
		private Keys $keys,
	) {
	}

	public function handle(Event $event): void {
		if ($event instanceof UserDeletedEvent) {
			$this->keys->forget($event->getUser()->getUID());
		}
	}
}
