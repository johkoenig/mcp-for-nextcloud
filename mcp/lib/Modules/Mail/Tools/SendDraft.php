<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);
namespace OCA\Mcp\Modules\Mail\Tools;

use OCA\Mcp\Mcp\Tools\{WriteTool, ToolContext, ToolDefinition};
use OCA\Mcp\Modules\Mail\Presentation\MailSchema;
use OCA\Mcp\Modules\Mail\Presentation\MailSendMessages;
use OCA\Mcp\Modules\Mail\Sending\SendDraftHandler;
use OCA\Mcp\Modules\Mail\Sending\SendDraftPreview;
use OCA\Mcp\Modules\Mail\Sending\MailSendTools;

/** Publishes `mail_send_draft` and delegates its plan and effect. */
final class SendDraft implements WriteTool {
	/**
	 * @param SendDraftHandler $work confirmed effect
	 * @param SendDraftPreview $plans effect-free preview
	 */
	public function __construct(private SendDraftHandler $work, private SendDraftPreview $plans) {}

	/** {@inheritDoc} */
	public static function definition(): ToolDefinition {
		return MailSchema::definition('mail_send_draft', MailSendTools::OPERATION, MailSendMessages::TOOL_SEND_DRAFT, [
			'draft_id' => MailSchema::id('Id of the saved draft in the Mail app, as the Mail app lists its drafts.'),
			'plan_state' => MailSchema::planState(),
		], ['draft_id'], null, [], false);
	}

	/** {@inheritDoc} */
	public function execute(array $arguments, ToolContext $context): array {
		return $this->work->handle($arguments, $context->userId);
	}

	/** {@inheritDoc} */
	public function preview(array $arguments, ToolContext $context): array {
		return $this->plans->plan($arguments, $context->userId);
	}
}
