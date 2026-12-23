<?php

declare(strict_types=1);

namespace OCA\Mihrab\Service;

/**
 * One way of asking mihrab-cli. Each answers the same questions with the same
 * JSON; `Times` does not know which it is talking to.
 *
 * @psalm-type Where = array{placeId?: string, lat?: float, lon?: float, asr?: string, hijri?: string}
 */
interface Source {
	/** @param Where $where */
	public function today(array $where): array;

	/**
	 * @param string $month '2027-03'
	 * @param Where $where
	 */
	public function month(string $month, array $where): array;

	public function places(string $query, int $limit): array;

	/** The recitations: `mihrab quran catalog`. */
	public function quran(): array;

	/** Whether it has a place of its own to answer for when none is given. */
	public function hasOwnPlace(): bool;

	/** @return array{kind: string, where: string, version: string} what is answering, or an exception that says why nothing is */
	public function status(): array;
}
