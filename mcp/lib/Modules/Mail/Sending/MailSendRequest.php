<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Mail\Sending;

use OCA\Mcp\Modules\Mail\Presentation\MailSendMessages;

use OCA\Mcp\Mcp\Tools\Validation\ArgumentValidationException;
use OCA\Mcp\Modules\Mail\Creation\MailDraftRequest;

/**
 * The message a call asks to send: the same fields and rules as a draft ({@see MailDraftRequest}: plain recipients by
 * field, a one-line subject, a plain text), read through it unchanged, plus what sending needs: at least one recipient,
 * or a reply_to message whose thread supplies them. No attachment, forward, HTML or sender other than the account.
 */
final class MailSendRequest {
	/**
	 * Keeps the message asked for.
	 *
	 * @param array{to:list<string>, cc:list<string>, bcc:list<string>} $recipients plain addresses by field
	 * @param string $subject one line
	 * @param string $body plain text
	 * @param int|null $replyTo id of the message answered in its thread, null for a new message
	 * @param bool $replyAll whether the other recipients of the answered message are answered too
	 * @return void
	 */
	private function __construct(
		public readonly array $recipients,
		public readonly string $subject,
		public readonly string $body,
		public readonly ?int $replyTo = null,
		public readonly bool $replyAll = false,
	) {
	}

	/**
	 * The request of a call.
	 *
	 * @param array<string, mixed> $arguments arguments validated against the schema
	 * @return self the request
	 * @throws ArgumentValidationException for a recipient that is not one plain address, a subject with a control
	 *     character, a text with NUL, or no recipient at all
	 */
	public static function from(array $arguments): self {
		\OCA\Mcp\Modules\Mail\Attaching\MailFileArguments::refuseDelivery($arguments);
		$draft = MailDraftRequest::from($arguments);
		$replyTo = $arguments['reply_to'] ?? null;
		if ($replyTo !== null && (!is_int($replyTo) || $replyTo < 1)) {
			throw new ArgumentValidationException('Invalid argument: reply_to', 'reply_to');
		}
		if ($replyTo !== null && $draft->recipients['to'] !== []) {
			throw new ArgumentValidationException('Invalid argument: to', 'to', MailSendMessages::replyToNoExtraTo());
		}
		if ($replyTo === null && $draft->recipients['to'] === [] && $draft->recipients['cc'] === [] && $draft->recipients['bcc'] === []) {
			throw new ArgumentValidationException('Invalid argument: to', 'to', MailSendMessages::noRecipient());
		}
		return new self($draft->recipients, $draft->subject, $draft->body, $replyTo, ($arguments['reply_all'] ?? false) === true);
	}

	/**
	 * The recipients of a field as the Mail app's Outbox takes them: one entry per address, labelled with the address.
	 *
	 * @param string $field to, cc or bcc
	 * @return list<array{email:string, label:string}> the entries
	 */
	public function outboxRecipients(string $field): array {
		return array_map(static fn (string $address): array => ['email' => $address, 'label' => $address], $this->recipients[$field]);
	}
}
