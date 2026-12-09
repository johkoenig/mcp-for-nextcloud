<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Mail\Sending;

use OCA\Mcp\Modules\Mail\Presentation\MailSendMessages;
use OCA\Mcp\Platform\FileAccess\CommonMessages;
use OCA\Mcp\Mcp\Confirmation\PlanState;

/**
 * The plan of sending a saved draft, built without writing to the Outbox or sending anything, and its {@see PlanState}.
 *
 * The plan shows the draft as it will be sent: the recipients by field, the subject and the text, read from the saved draft;
 * the account and its Sent folder by id. It always says the message may leave the organization and cannot be undone, that
 * "sent" is the SMTP server's acceptance, not delivery, and that each confirmation sends again. The plan state covers the
 * account, the Sent folder, the draft id and the whole draft content.
 */
final class SendDraftPlan {
	/** MCP tool name of the plan. */
	public const TOOL = 'mail_send_draft';

	/**
	 * Receives the plan states.
	 *
	 * @param PlanState $states the instance's plan states
	 * @return void
	 */
	public function __construct(
		private PlanState $states,
	) {
	}

	/**
	 * The plan.
	 *
	 * @param string $userId authenticated user UID
	 * @param array{account:object, sent:object, senderName:string, senderAddress:string} $from the account, its Sent
	 *     folder and the sender
	 * @param array{id:int, subject:string, recipients:array{to:list<string>, cc:list<string>, bcc:list<string>}, bodyHash:string} $draft
	 *     the saved draft as the plan shows it
	 * @param bool $changed whether a confirmed call found this instead of the approved plan: a warning says so first
	 * @return array<string, mixed> the plan
	 */
	public function plan(string $userId, array $from, array $draft, bool $changed = false): array {
		return [
			'action' => self::TOOL,
			'target' => ['accountId' => (int)$from['account']->getId(), 'sentMailboxId' => (int)$from['sent']->getId(), 'draftId' => $draft['id']],
			'mail' => $draft['recipients'] + ['subject' => $draft['subject']],
			'message' => CommonMessages::planNothingChanged(),
			'notes' => [MailSendMessages::mayLeave(), MailSendMessages::acceptedNotDelivered(), MailSendMessages::eachConfirmSends()],
			PlanState::ARGUMENT => $this->state($userId, $from, $draft),
		] + ($changed ? ['warnings' => [['message' => MailSendMessages::planChanged()]]] : []);
	}

	/**
	 * The plan state of sending a draft.
	 *
	 * @param string $userId authenticated user UID
	 * @param array{account:object, sent:object, senderName:string, senderAddress:string} $from the account, its Sent
	 *     folder and the sender
	 * @param array{id:int, subject:string, recipients:array{to:list<string>, cc:list<string>, bcc:list<string>}, bodyHash:string} $draft
	 *     the saved draft
	 * @return string the state
	 */
	public function state(string $userId, array $from, array $draft): string {
		return $this->states->of(self::TOOL, $userId, [
			'account' => (int)$from['account']->getId(),
			'sent' => (int)$from['sent']->getId(),
			'draft' => $draft['id'],
			'recipients' => $draft['recipients'],
			'subject' => $draft['subject'],
			'body' => $draft['bodyHash'],
		]);
	}
}
