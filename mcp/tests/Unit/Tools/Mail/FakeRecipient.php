<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Tools\Mail;

/** Test-only stand-in for an OCA\Mail\Db\Recipient: the type and address the send-draft plan reads. */
final class FakeRecipient {
	/**
	 * @param string $type to, cc or bcc
	 * @param string $email the address
	 */
	public function __construct(
		private string $type,
		private string $email,
	) {
	}

	/** @return string the recipient type */
	public function getType(): string {
		return $this->type;
	}

	/** @return string the address */
	public function getEmail(): string {
		return $this->email;
	}
}
