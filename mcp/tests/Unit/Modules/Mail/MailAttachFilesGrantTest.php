<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);
namespace OCA\Mcp\Tests\Unit\Modules\Mail;

use OCA\Mcp\Access\Grants\{GrantCatalog, GrantPolicy};
use OCA\Mcp\Tests\Unit\{ArrayGroupBackend, InMemoryConfig};
use OCA\Mcp\Tests\Unit\OAuth\Storage\InMemoryOAuthStore;
use PHPUnit\Framework\TestCase;

/** Issue 76 folds attach_files into draft: the operation is gone and a saved attach_files grant never grants draft. */
final class MailAttachFilesGrantTest extends TestCase {
	/** @return void New installs and users/groups with every earlier Mail operation still deny draft through a saved attach_files grant. */
	public function testFreshAndUpgradedPoliciesKeepDraftDeniedThroughLegacyAttachFiles(): void {
		self::assertNotContains('attach_files', GrantCatalog::CATALOG['mail']);
		self::assertFalse(GrantPolicy::defaultGranted('mail', 'draft'));
		$data = new InMemoryConfig();
		$data->groupBackends = [new ArrayGroupBackend(static fn (): array => ['team' => ['bob']])];
		$config = $data->mock($this);
		$policy = InMemoryConfig::policy($config, new InMemoryOAuthStore());
		self::assertFalse($policy->granted('alice', 'mail', 'draft'));
		$legacy = ['read', 'messages', 'attachments', 'flags', 'move', 'draft', 'send', 'save', 'reply', 'attach_files'];
		$data->user['alice']['mcp']['grant_mail_attach_files'] = '1';
		InMemoryConfig::groupPolicy($config, 'team', ['mail' => $legacy]);
		$before = [$data->user, $data->app, $data->revision, $data->authEpoch];
		self::assertFalse($policy->granted('alice', 'mail', 'draft'), 'a saved attach_files grant folds into draft but starts denied');
		self::assertFalse($policy->granted('bob', 'mail', 'draft'));
		self::assertSame($before, [$data->user, $data->app, $data->revision, $data->authEpoch]);
		$policy->setGrant('alice', 'mail', 'draft', true);
		self::assertTrue($policy->granted('alice', 'mail', 'draft'));
		self::assertFalse($policy->granted('bob', 'mail', 'draft'));
	}
}
