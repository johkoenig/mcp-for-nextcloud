<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Mail\Sending;

use OCA\Mcp\Modules\Mail\Integration\MailSendOutbox;
use OCA\Mcp\Modules\Mail\Integration\MailServices;
use OCA\Mcp\Modules\Mail\MailUnavailableException;
use OCA\Mcp\Mcp\Confirmation\PlanChanged;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Mcp\Tools\Results\ToolResult;

/**
 * Backs `mail_send_draft`: one saved draft of the user, sent through the Mail app's own draft send (OutboxService), after a
 * confirmed plan.
 *
 * A call without `confirm` gets the plan ({@see SendDraftPlan}) without sending. A confirmed call reads the draft and its
 * account again ({@see SendDraftPreview::draft()}), requires the `plan_state` of the plan and answers with the new plan when
 * the account, the Sent folder or the draft are not the approved ones ({@see PlanChanged}). Then the Mail app sends the draft
 * ({@see MailSendOutbox::sendDraft()}) and the answer says what its recorded status means ({@see MailSendOutcome}).
 */
final class SendDraftHandler {
	/** MCP tool name this handler serves. */
	public const TOOL = SendDraftPlan::TOOL;

	/**
	 * Receives the draft lookup, the plan, the send and the Mail classes.
	 *
	 * @param SendDraftPreview $lookup the saved draft, read again on the confirmed call
	 * @param SendDraftPlan $plans the plan and its state
	 * @param MailSendOutbox $outbox sends the draft through the Mail app
	 * @param MailServices $services resolver of the Mail classes, for the status values
	 * @return void
	 */
	public function __construct(
		private SendDraftPreview $lookup,
		private SendDraftPlan $plans,
		private MailSendOutbox $outbox,
		private MailServices $services,
	) {
	}

	/**
	 * The confirmed send of a saved draft.
	 *
	 * @param array<string, mixed> $arguments validated tool arguments with plan_state
	 * @param string $userId authenticated user UID
	 * @return array{content:list<array{type:string, text:string}>} MCP result
	 * @throws PlanChanged when the draft, its account or its Sent folder are not the approved ones: nothing is sent
	 * @throws ToolFailure when no draft of the user has this id, or the send failed (outcome unknown)
	 * @throws MailUnavailableException when Mail is not available for the user
	 */
	public function handle(array $arguments, string $userId): array {
		PlanState::require($arguments);
		[$from, $draft] = $this->lookup->draft($userId, (int)$arguments['draft_id']);
		if (!PlanState::matches($this->plans->state($userId, $from, $draft), $arguments)) {
			throw new PlanChanged($this->plans->plan($userId, $from, $draft, true));
		}
		$statuses = $this->services->localMessageStatuses($userId, MailSendOutcome::STATUSES);
		$result = $this->outbox->sendDraft($userId, $from['account'], $draft['id']);
		return ToolResult::json(['accountId' => (int)$from['account']->getId(), 'draftId' => $draft['id']]
			+ MailSendOutcome::of($result, $statuses));
	}
}
