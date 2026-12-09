<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Mail\Presentation;

use OCA\Mcp\L10n\Translator;

/** Texts of a reply sent through mail_send_message: what its plan and refusals tell the user. */
final class MailReplyMessages {
	/** Constructor of a class with static members only. */
	private function __construct() {
	}

	/**
	 * Refusal of a reply without the read permission.
	 *
	 * @return string the message in the language of the current user
	 */
	public static function needsMessages(): string {
		return Translator::t('A reply also needs the Mail read permission, because it reads the message it answers. Ask your administrator.');
	}

	/**
	 * Refusal of a message that names no Message-ID the reply could refer to.
	 *
	 * @return string the message in the language of the current user
	 */
	public static function noMessageId(): string {
		return Translator::t('This message has no Message-ID a reply can refer to, so it cannot be answered in its thread. Send a new message instead.');
	}

	/**
	 * Refusal of a message whose own addresses cannot be used as recipients.
	 *
	 * @return string the message in the language of the current user
	 */
	public static function unusableAddress(): string {
		return Translator::t('The message to answer has an address a reply cannot use. Send a new message with the recipients you choose instead.');
	}

	/**
	 * Refusal of a message whose subject cannot be the reply's.
	 *
	 * @return string the message in the language of the current user
	 */
	public static function unusableSubject(): string {
		return Translator::t('The subject of the message to answer cannot be used in a reply; give the subject yourself.');
	}

	/**
	 * Refusal of a reply that would go to nobody.
	 *
	 * @return string the message in the language of the current user
	 */
	public static function nobodyToAnswer(): string {
		return Translator::t('The message to answer has no sender or recipient other than this account; give the recipients in cc or bcc.');
	}

	/**
	 * Note of every reply plan: the native answered flag, which may reach copies in folders the plan does not name.
	 *
	 * @return string the message in the language of the current user
	 */
	public static function answeredCopies(): string {
		return Translator::t('After sending, the Mail app marks the message as answered, and may also mark other copies of it in other folders of this account; it does not say which ones.');
	}

	/**
	 * Note of every reply plan: what the thread headers carry.
	 *
	 * @return string the message in the language of the current user
	 */
	public static function parentOnly(): string {
		return Translator::t('The reply refers to the message it answers in In-Reply-To and References; References names only that message, not earlier ones of the conversation.');
	}

	/**
	 * Note of every reply plan: what the reply does not take from the original.
	 *
	 * @return string the message in the language of the current user
	 */
	public static function notQuoted(): string {
		return Translator::t('The original message is not quoted and its attachments are not sent again.');
	}

	/**
	 * Warning of a confirmed call that found another plan.
	 *
	 * @return string the message in the language of the current user
	 */
	public static function planChanged(): string {
		return Translator::t('The message to answer, the account, its Sent folder or the recipients changed since the plan; nothing was sent. Check this plan before you confirm.');
	}
}
