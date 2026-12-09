<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Mail;

use OCA\Mcp\Access\Grants\GrantCatalog;
use OCA\Mcp\Access\Grants\GrantPolicy;
use OCA\Mcp\Modules\Mail\Tools\SendMessage;
use OCA\Mcp\Tests\Unit\ArrayGroupBackend;
use OCA\Mcp\Tests\Unit\InMemoryConfig;
use OCA\Mcp\Tests\Unit\OAuth\Storage\InMemoryOAuthStore;
use PHPUnit\Framework\TestCase;

/**
 * The issue 76 model folds the old reply operation into send: `reply` is no longer in the catalog, a saved
 * grant_mail_reply never grants mail.send (the folded operation starts denied), and replies go through
 * mail_send_message with reply_to under the send grant. Renames keep their saved decision: a saved
 * grant_mail_messages decides mail.read when the new key is absent.
 */
final class MailReplyGrantTest extends TestCase {
	/** The seven operations of the issue 76 model. */
	private const CURRENT = ['read', 'read_attachments', 'save_attachments', 'flags', 'move', 'draft', 'send'];

	/**
	 * @return void the catalog is the seven-operation model; the send tool carries the reply, and reply is gone
	 */
	public function testCatalogIsTheSevenOperationModelAndSendCarriesTheReply(): void {
		self::assertSame(self::CURRENT, GrantCatalog::CATALOG['mail']);
		self::assertSame('send', SendMessage::definition()->operation);
		self::assertArrayHasKey('reply_to', SendMessage::definition()->inputSchema['properties']);
		self::assertFalse(GrantPolicy::inCatalog('mail', 'reply'));
		self::assertFalse(GrantPolicy::inCatalog('mail', 'attach_files'));
		self::assertSame(['messages'], GrantCatalog::legacyOperations('mail', 'read'));
		self::assertSame(['attachments'], GrantCatalog::legacyOperations('mail', 'read_attachments'));
		self::assertSame(['save'], GrantCatalog::legacyOperations('mail', 'save_attachments'));
		self::assertSame([], GrantCatalog::legacyOperations('mail', 'send'));
		self::assertSame([], GrantCatalog::legacyOperations('mail', 'draft'));
	}

	/**
	 * @return void a saved grant_mail_reply or grant_mail_attach_files never grants send or draft: the folded
	 *              operations start denied, and reading the saved policy rewrites nothing
	 */
	public function testFoldedLegacyGrantsStartDenied(): void {
		$data = new InMemoryConfig();
		$data->groupBackends = [new ArrayGroupBackend(static fn (): array => ['team' => ['bob']])];
		$config = $data->mock($this);
		$policy = InMemoryConfig::policy($config, new InMemoryOAuthStore());
		$data->user['alice']['mcp']['grant_mail_reply'] = '1';
		$data->user['alice']['mcp']['grant_mail_attach_files'] = '1';
		$data->user['bob']['mcp']['grant_mail_reply'] = '1';
		$saved = [$data->user, $data->app, $data->revision, $data->authEpoch];
		foreach (['alice', 'bob'] as $uid) {
			self::assertFalse($policy->granted($uid, 'mail', 'send'), $uid . ' send');
			self::assertFalse($policy->granted($uid, 'mail', 'draft'), $uid . ' draft');
		}
		self::assertSame($saved, [$data->user, $data->app, $data->revision, $data->authEpoch]);
	}

	/**
	 * @return void a saved grant_mail_messages decides mail.read while its own key is absent, and a saved
	 *              grant_mail_save decides mail.save_attachments
	 */
	public function testRenamedLegacyGrantsKeepTheirDecision(): void {
		$data = new InMemoryConfig();
		$config = $data->mock($this);
		$policy = InMemoryConfig::policy($config, new InMemoryOAuthStore());
		$data->user['alice']['mcp']['grant_mail_messages'] = '0';
		$data->user['alice']['mcp']['grant_mail_attachments'] = '1';
		$data->user['alice']['mcp']['grant_mail_save'] = '1';
		$data->user['bob']['mcp']['grant_mail_messages'] = '1';
		self::assertFalse($policy->granted('alice', 'mail', 'read'), 'a saved messages deny folds into read');
		self::assertTrue($policy->granted('alice', 'mail', 'read_attachments'));
		self::assertTrue($policy->granted('alice', 'mail', 'save_attachments'));
		self::assertTrue($policy->granted('bob', 'mail', 'read'), 'a saved messages allow folds into read');
		self::assertFalse($policy->granted('bob', 'mail', 'read_attachments'), 'no attachments decision was saved');
	}

	/**
	 * @return void an explicit send grant allows that user only and implies no other operation
	 */
	public function testOnlyAnExplicitGrantAllowsIt(): void {
		$data = new InMemoryConfig();
		$policy = InMemoryConfig::policy($data->mock($this), new InMemoryOAuthStore());
		$policy->setGrant('alice', 'mail', 'send', true);
		self::assertTrue($policy->granted('alice', 'mail', 'send'));
		self::assertFalse($policy->granted('bob', 'mail', 'send'));
		self::assertFalse($policy->granted('alice', 'mail', 'draft'), 'mail.send alone never grants drafts');
		$policy->setGrant('alice', 'mail', 'send', false);
		self::assertFalse($policy->granted('alice', 'mail', 'send'));
	}

	/**
	 * @return void the admin page keeps the cumulative Read, Modify, Draft and Send levels, with send in the last
	 *              tier, among the writes that warn before being granted
	 */
	public function testAdminLevelsKeepTheCumulativeTiers(): void {
		$source = (string)file_get_contents(dirname(__DIR__, 4) . '/src/admin/access/levels/mail.js');
		self::assertSame(1, preg_match('/catalog\\.tiers\\.mail = (\\[.*\\])/', $source, $match));
		$tiers = json_decode(str_replace("'", '"', $match[1]), true, flags: JSON_THROW_ON_ERROR);
		self::assertSame(['send'], $tiers[count($tiers) - 1]);
		self::assertSame(['draft'], $tiers[count($tiers) - 2]);
		self::assertMatchesRegularExpression("/const WRITE_OPERATIONS = \\[[^\\]]*'send'[^\\]]*\\]/", $source);
	}
}
