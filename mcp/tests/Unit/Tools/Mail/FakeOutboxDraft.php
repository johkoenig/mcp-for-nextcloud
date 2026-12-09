<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Tools\Mail;

/**
 * Test-only stand-in for a saved OCA\Mail\Db\LocalMessage of type draft in the Outbox: the fields the send-draft tool
 * reads for its plan and outcome.
 */
final class FakeOutboxDraft {
	/** Status the send chain recorded. */
	public ?int $status = null;

	/** The message as the Mail app built it, once sent. */
	public ?string $raw = null;

	/**
	 * Keeps the fields of a saved draft.
	 *
	 * @param int $id Outbox id
	 * @param int $type LocalMessage type
	 * @param int $accountId account it belongs to
	 * @param string $subject subject
	 * @param string $body plain text
	 * @param list<object> $recipients recipient entries with getType() and getEmail()
	 * @return void
	 */
	public function __construct(
		private int $id,
		private int $type,
		private int $accountId,
		private string $subject,
		private string $body,
		private array $recipients,
	) {
	}

	/** @return int the Outbox id */
	public function getId(): int {
		return $this->id;
	}

	/** @return int the LocalMessage type */
	public function getType(): int {
		return $this->type;
	}

	/** @return int the account id */
	public function getAccountId(): int {
		return $this->accountId;
	}

	/** @return string the subject */
	public function getSubject(): string {
		return $this->subject;
	}

	/** @return string the plain text */
	public function getBodyPlain(): string {
		return $this->body;
	}

	/** @return null no HTML body in these drafts */
	public function getBodyHtml(): ?string {
		return null;
	}

	/** @return list<object> the recipients */
	public function getRecipients(): array {
		return $this->recipients;
	}

	/** @return int|null the status the send chain recorded */
	public function getStatus(): ?int {
		return $this->status;
	}

	/** @return string|null the built message, once sent */
	public function getRaw(): ?string {
		return $this->raw;
	}
}
