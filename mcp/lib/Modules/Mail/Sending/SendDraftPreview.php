<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Mail\Sending;

use OCA\Mcp\Modules\Mail\Integration\MailServices;
use OCA\Mcp\Modules\Mail\MailUnavailableException;
use OCA\Mcp\Modules\Mail\Presentation\MailSendMessages;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;

/** Plans sending a saved draft without sending it. */
final class SendDraftPreview {
	/**
	 * @param MailServices $services resolver of the Mail classes
	 * @param MailSendAccount $accounts actor account and Sent folder
	 * @param SendDraftPlan $plans send-draft snapshot and PlanState
	 */
	public function __construct(
		private MailServices $services,
		private MailSendAccount $accounts,
		private SendDraftPlan $plans,
	) {}

	/**
	 * The plan of a call without confirm.
	 *
	 * @param array<string, mixed> $arguments validated tool arguments: draft_id
	 * @param string $userId authenticated user UID
	 * @return array<string, mixed> the plan
	 * @throws ToolFailure when no draft of the user has this id, or the account is not the user's or has no Sent folder
	 * @throws MailUnavailableException when Mail is not available for the user
	 */
	public function plan(array $arguments, string $userId): array {
		[$from, $draft] = $this->draft($userId, (int)$arguments['draft_id']);
		return $this->plans->plan($userId, $from, $draft);
	}

	/**
	 * The account and the draft summary of a saved draft of the user.
	 *
	 * @param string $userId authenticated user UID
	 * @param int $draftId id of the saved draft
	 * @return array{0: array{account:object, sent:object, senderName:string, senderAddress:string}, 1: array{id:int, subject:string, recipients:array{to:list<string>, cc:list<string>, bcc:list<string>}, bodyHash:string}}
	 * @throws ToolFailure when no draft of the user has this id
	 * @throws MailUnavailableException when Mail is not available for the user
	 */
	public function draft(string $userId, int $draftId): array {
		$local = $this->services->outboxService($userId)->getMessage($draftId, $userId);
		$draftType = defined('OCA\\Mail\\Db\\LocalMessage::TYPE_DRAFT') ? constant('OCA\\Mail\\Db\\LocalMessage::TYPE_DRAFT') : null;
		if ($local === null || ($draftType !== null && (int)$local->getType() !== (int)$draftType)) {
			throw new ToolFailure(MailSendMessages::draftNotFound());
		}
		$from = $this->accounts->resolve($userId, (int)$local->getAccountId());
		$recipients = ['to' => [], 'cc' => [], 'bcc' => []];
		foreach ((array)$local->getRecipients() as $recipient) {
			$field = strtolower((string)$recipient->getType());
			$field = $field === 'to' || $field === 'cc' || $field === 'bcc' ? $field : 'to';
			$recipients[$field][] = (string)$recipient->getEmail();
		}
		$body = (string)($local->getBodyPlain() ?? $local->getBodyHtml() ?? '');
		$draft = ['id' => $draftId, 'subject' => (string)$local->getSubject(), 'recipients' => $recipients, 'bodyHash' => hash('sha256', $body)];
		return [$from, $draft];
	}
}
