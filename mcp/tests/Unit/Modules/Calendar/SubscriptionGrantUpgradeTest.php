<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Calendar;

use OCA\Mcp\Access\Grants\GrantCatalog;
use OCA\Mcp\Access\Grants\GrantPolicy;
use OCA\Mcp\Tests\Unit\ArrayGroupBackend;
use OCA\Mcp\Tests\Unit\InMemoryConfig;
use OCA\Mcp\Tests\Unit\OAuth\Storage\InMemoryOAuthStore;
use PHPUnit\Framework\TestCase;

/** Subscriptions are read-only calendars: 'subscriptions' folds into 'read', which is allowed by default. */
final class SubscriptionGrantUpgradeTest extends TestCase {
	/** @return void the removed operation is no longer cataloged, folds into read, and read starts allowed */
	public function testSubscriptionsFoldIntoRead(): void {
		self::assertSame(['read', 'create', 'edit', 'move', 'delete', 'transfer', 'availability'], GrantCatalog::CATALOG['calendar']);
		self::assertFalse(GrantPolicy::inCatalog('calendar', 'subscriptions'));
		self::assertSame(['read'], GrantCatalog::migratedOperations('calendar', 'subscriptions'));
		self::assertTrue(GrantPolicy::defaultGranted('calendar', 'read'));
		$data = new InMemoryConfig();
		self::assertTrue(InMemoryConfig::policy($data->mock($this), new InMemoryOAuthStore())->granted('alice', 'calendar', 'read'));
		self::assertSame([], $data->user);
	}

	/** @return void a stored allow of the removed subscriptions operation keeps read allowed for the user and the group members */
	public function testStoredSubscriptionsGrantMigratesToRead(): void {
		$data = new InMemoryConfig();
		$data->groupBackends = [new ArrayGroupBackend(static fn (): array => ['team' => ['bob']])];
		$config = $data->mock($this);
		$config->setUserValue('alice', GrantPolicy::APP, 'grant_calendar_subscriptions', '1');
		InMemoryConfig::groupPolicy($config, 'team', ['calendar' => ['subscriptions']]);
		$db = InMemoryConfig::groupDatabase($config)->dbal;
		$rows = $db->fetchAllAssociative('SELECT * FROM mcp_group_grants ORDER BY module, operation');
		$saved = [$data->user, $data->app, $data->revision, $data->authEpoch];
		$policy = InMemoryConfig::policy($config, new InMemoryOAuthStore());
		foreach (['alice', 'bob'] as $uid) {
			self::assertTrue($policy->granted($uid, 'calendar', 'read'), $uid);
			self::assertFalse($policy->granted($uid, 'calendar', 'edit'), $uid);
		}
		self::assertSame($saved, [$data->user, $data->app, $data->revision, $data->authEpoch]);
		self::assertSame($rows, $db->fetchAllAssociative('SELECT * FROM mcp_group_grants ORDER BY module, operation'));
	}

	/** @return void an individual deny of read wins over a stored allow of the removed subscriptions operation */
	public function testIndividualDenyOfReadWinsOverTheMigration(): void {
		$data = new InMemoryConfig();
		$config = $data->mock($this);
		$config->setUserValue('alice', GrantPolicy::APP, 'grant_calendar_subscriptions', '1');
		$policy = InMemoryConfig::policy($config, new InMemoryOAuthStore());
		$policy->setGrant('alice', 'calendar', 'read', false);
		self::assertFalse($policy->granted('alice', 'calendar', 'read'));
	}
}
