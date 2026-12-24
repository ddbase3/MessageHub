<?php declare(strict_types=1);

/***********************************************************************
 * This file is part of MessageHub for BASE3 Framework.
 *
 * MessageHub implements queue-based messaging for BASE3 applications.
 * It manages templates, retries, deliveries and transport discovery.
 * Transport-neutral contracts are defined by MessagingFoundation.
 *
 * Developed by Daniel Dahme
 * Licensed under GPL-3.0-or-later
 * https://www.gnu.org/licenses/gpl-3.0.en.html
 *
 * https://base3.de/v/messagehub
 * https://github.com/ddbase3/MessageHub
 **********************************************************************/

namespace Base3\MessageHub\Service;

use Base3\CoreFoundation\Usermanager\Api\IAudienceCatalog;
use Base3\CoreFoundation\Usermanager\Api\IUsermanager;
use Base3\CoreFoundation\Usermanager\User;
use Base3\MessagingFoundation\Dto\Message;

/**
 * Resolves the same recipient eligibility for preview and the dispatcher.
 */
final class MailingRecipients {
	public function __construct(
		private readonly IUsermanager $users,
		private readonly IAudienceCatalog $audiences,
		private readonly NotificationPreferences $preferences
	) {}

	/**
	 * @return array<string,array{user:User,reason:string}> Deduplicated matches keyed by authority owner hash.
	 */
	public function resolve(string $type, array $audience): array {
		$this->audiences->validateAudience($audience);
		if ($audience === []) return [];
		$rows = [];
		foreach ($this->users->getAllUsers() as $candidate) {
			if (!$candidate instanceof User || (string)$candidate->id === '' || (string)$candidate->id === 'internal') continue;
			$user = $this->users->getUserById($candidate->id);
			if (!$user instanceof User || (string)$candidate->id !== (string)$user->id) continue;
			$key = $this->preferences->owner($user);
			if (isset($rows[$key]) || !$this->audiences->matchesAudience($user, $audience)) continue;
			$rows[$key] = ['user' => $user, 'reason' => $this->reason($type, $user)];
		}
		ksort($rows, SORT_STRING);
		return $rows;
	}

	public function user(string $id): User {
		foreach ($this->users->getAllUsers() as $candidate) {
			if ($candidate instanceof User && (string)$candidate->id === $id) return $this->preferences->recipient($id);
		}
		throw new \RuntimeException('Recipient not in the active directory.');
	}

	public function reason(string $type, User $user): string {
		$probe = new Message($type, '', '');
		return $this->preferences->destinations($user, $probe, false) === [] ? 'no_destination' : 'eligible';
	}
}
