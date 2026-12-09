<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Mail\Sending;

use OCA\Mcp\Modules\Mail\Presentation\MailSendMessages;
use OCA\Mcp\Modules\Mail\Integration\MailSendOutbox;

use InvalidArgumentException;
use OCA\Mcp\Access\Grants\GrantPolicy;
use OCA\Mcp\Modules\Mail\Creation\MailDraftRequest;
use OCA\Mcp\Modules\Mail\Integration\MailBodyReader;
use OCA\Mcp\Modules\Mail\Locating\MailMessageLocator;
use OCA\Mcp\Modules\Mail\Replying\MailReplyPlan;
use OCA\Mcp\Modules\Mail\Replying\MailReplySource;
use OCA\Mcp\Modules\Mail\Sending\SendMessageHandler;
use OCA\Mcp\Modules\Mail\Integration\MailGateway;
use OCA\Mcp\Modules\Mail\Integration\MailMessageGateway;
use OCA\Mcp\Modules\Mail\MailModule;
use OCA\Mcp\Modules\Mail\Integration\MailServices;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCP\App\IAppManager;

/**
 * The send tools of the Mail module: their definitions, their plans and the delegation of a confirmed call to their
 * handlers. `mail_send_message` sends a new message or, with `reply_to`, a reply in a thread; `mail_send_draft` sends
 * one saved draft.
 *
 * It writes, and cannot be undone, so its operation is the separate grant `mail.send`, which starts denied like every
 * operation but read ({@see GrantPolicy::defaultGranted()}), also for policies stored before it existed: no read grant and
 * no other Mail write opens it, and it needs none of them (what they would show is left out of its plan without them).
 * The registry asks for `confirm` and shows the plan first. It carries the app id, so it is hidden while Mail is not
 * enabled for the user or is older than MCP supports.
 */
final class MailSendTools {
	/** Grant operation of the send tool. */
	public const OPERATION = 'send';

	/**
	 * Receives the Mail classes, the account boundary and what the plan needs.
	 *
	 * @param MailServices $services resolver of the Mail classes
	 * @param MailGateway $accounts read-only access to the accounts of the Mail app
	 * @param MailMessageGateway $messages injected message boundary, including the current operation's scope
	 * @param PlanState $states the instance's plan states
	 * @param GrantPolicy $grants who may read what, for the plan
	 * @param IAppManager $apps app manager, for the installed Mail version of the plan's Bcc note
	 * @return void
	 */
	public function __construct(
		private MailServices $services,
		private MailGateway $accounts,
		private MailMessageGateway $messages,
		private PlanState $states,
		private GrantPolicy $grants,
		private IAppManager $apps,
	) {
	}

	/**
	 * The definition of the tool; static, so it never depends on the services of an instance.
	 *
	 * @return list<array{name:string, description:string, inputSchema:array<string, mixed>, module:string, operation:string, grantAnyOf?:list<string>, app:string, requires?:list<string>}> published definitions in tools/list order
	 */
	public static function definitions(): array {
		return [\OCA\Mcp\Modules\Mail\Tools\SendMessage::definition()->toArray(), \OCA\Mcp\Modules\Mail\Tools\SendDraft::definition()->toArray()];
	}

	/**
	 * Whether a tool name is a send tool.
	 *
	 * @param string $name tool name
	 * @return bool true for mail_send_message and mail_send_draft
	 */
	public static function handles(string $name): bool {
		return in_array($name, [SendMessageHandler::TOOL, SendDraftHandler::TOOL], true);
	}

	/**
	 * The plan of a call without confirm.
	 *
	 * @param string $name tool name from definitions()
	 * @param array<string, mixed> $arguments validated arguments
	 * @param string $userId authenticated user UID
	 * @return array<string, mixed> the plan
	 * @throws InvalidArgumentException for a tool this class does not have, or a value the message cannot carry
	 * @throws \OCA\Mcp\Mcp\Tools\Results\ToolFailure when the account is not the user's or has no Sent folder, or Mail is not
	 *     available
	 */
	public function preview(string $name, array $arguments, string $userId): array {
		if ($name === SendDraftHandler::TOOL) {
			return (new SendDraftPreview($this->services, new MailSendAccount($this->accounts, $this->messages), new SendDraftPlan($this->states)))->plan($arguments, $userId);
		}
		if (!self::handles($name)) { throw new InvalidArgumentException('Unknown tool'); }
		return (new SendMessagePreview(new MailSendAccount($this->accounts, $this->messages), new MailSendPlan($this->states, $this->grants, $this->apps), $this->replySource(), $this->replyPlan()))->plan($arguments, $userId);
	}

	/**
	 * The confirmed send.
	 *
	 * @param string $name tool name from definitions()
	 * @param array<string, mixed> $arguments validated arguments with confirm: true
	 * @param string $userId authenticated user UID
	 * @return array{content:list<array{type:string, text:string}>} MCP result
	 * @throws InvalidArgumentException for a tool this class does not have, a call without plan_state or a value the
	 *     message cannot carry
	 * @throws \OCA\Mcp\Mcp\Confirmation\PlanChanged when the account, the sender, the Sent folder or the arguments are not the
	 *     approved ones
	 * @throws \OCA\Mcp\Mcp\Tools\Results\ToolFailure when the message was not sent for certain or the outcome is unknown, or Mail is
	 *     not available
	 */
	public function call(string $name, array $arguments, string $userId): array {
		if ($name === SendDraftHandler::TOOL) {
			return (new SendDraftHandler(new SendDraftPreview($this->services, new MailSendAccount($this->accounts, $this->messages), new SendDraftPlan($this->states)),
				new SendDraftPlan($this->states), new MailSendOutbox($this->services), $this->services))->handle($arguments, $userId);
		}
		if (!self::handles($name)) {
			throw new InvalidArgumentException('Unknown tool');
		}
		return (new SendMessageHandler(new MailSendAccount($this->accounts, $this->messages),
			new MailSendPlan($this->states, $this->grants, $this->apps), new MailSendOutbox($this->services), $this->services, $this->replySource(), $this->replyPlan()))->handle($arguments, $userId);
	}

	/** @return MailReplySource the message a reply_to answers, read with mail.read */
	private function replySource(): MailReplySource {
		return new MailReplySource($this->grants, new MailMessageLocator($this->accounts, $this->messages),
			new MailSendAccount($this->accounts, $this->messages), new MailBodyReader($this->services));
	}

	/** @return MailReplyPlan the reply plan and its PlanState */
	private function replyPlan(): MailReplyPlan {
		return new MailReplyPlan($this->states, $this->grants, $this->apps);
	}
}
