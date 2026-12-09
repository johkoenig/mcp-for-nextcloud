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

/**
 * Recurring series are no separate operation: 'recurrence' was removed from the catalog and folds into 'create' and
 * 'edit'. A stored allow of the removed operation migrates to both, unless they carry an individual value of their
 * own, and reading the policy rewrites nothing.
 */
final class RecurrenceGrantTest extends TestCase {
	/** Calendar operations after the fold: recurring series are plain events for create and edit. */
	private const BASE = ['read', 'create', 'edit', 'move', 'delete', 'transfer', 'availability'];

	/** @return void the catalog lists only the base operations; the removed one is no longer a grant */
	public function testRemovedOperationIsNoLongerCataloged(): void {
		self::assertSame(self::BASE, GrantCatalog::CATALOG['calendar']);
		self::assertFalse(GrantPolicy::inCatalog('calendar', 'recurrence'));
		self::assertSame(['create', 'edit'], GrantCatalog::migratedOperations('calendar', 'recurrence'));
		$data = new InMemoryConfig();
		$policy = InMemoryConfig::policy($data->mock($this), new InMemoryOAuthStore());
		self::assertFalse($policy->granted('alice', 'calendar', 'create'));
		self::assertSame([], $data->user);
	}

	/**
	 * @return void a stored allow of the removed recurrence operation migrates to create and edit for the user and for
	 *              the members of a group that held it, and reading the policy rewrites nothing
	 */
	public function testStoredRecurrenceGrantMigratesToCreateAndEdit(): void {
		$data = new InMemoryConfig();
		$data->groupBackends = [new ArrayGroupBackend(static fn (): array => ['team' => ['bob']])];
		$config = $data->mock($this);
		$config->setUserValue('alice', GrantPolicy::APP, 'grant_calendar_recurrence', '1');
		InMemoryConfig::groupPolicy($config, 'team', ['calendar' => ['recurrence']]);
		$db = InMemoryConfig::groupDatabase($config)->dbal;
		$rows = $db->fetchAllAssociative('SELECT * FROM mcp_group_grants ORDER BY module, operation');
		$saved = [$data->user, $data->app, $data->revision, $data->authEpoch];
		$policy = InMemoryConfig::policy($config, new InMemoryOAuthStore());
		foreach (['alice', 'bob'] as $uid) {
			self::assertTrue($policy->granted($uid, 'calendar', 'create'), $uid . ' create');
			self::assertTrue($policy->granted($uid, 'calendar', 'edit'), $uid . ' edit');
			self::assertFalse($policy->granted($uid, 'calendar', 'delete'), $uid . ' delete');
		}
		self::assertFalse($policy->granted('carol', 'calendar', 'create'));
		self::assertSame($saved, [$data->user, $data->app, $data->revision, $data->authEpoch]);
		self::assertSame($rows, $db->fetchAllAssociative('SELECT * FROM mcp_group_grants ORDER BY module, operation'));
	}

	/** @return void an individual value of a surviving operation wins over the migrated legacy allow */
	public function testIndividualSurvivingValueWinsOverTheMigration(): void {
		$data = new InMemoryConfig();
		$config = $data->mock($this);
		$config->setUserValue('alice', GrantPolicy::APP, 'grant_calendar_recurrence', '1');
		$policy = InMemoryConfig::policy($config, new InMemoryOAuthStore());
		$policy->setGrant('alice', 'calendar', 'create', false);
		self::assertFalse($policy->granted('alice', 'calendar', 'create'));
		self::assertTrue($policy->granted('alice', 'calendar', 'edit'));
	}

	/** @return void a stored deny of the removed operation folds into nothing */
	public function testStoredDenyMigratesToNothing(): void {
		$data = new InMemoryConfig();
		$config = $data->mock($this);
		$config->setUserValue('alice', GrantPolicy::APP, 'grant_calendar_recurrence', '0');
		$policy = InMemoryConfig::policy($config, new InMemoryOAuthStore());
		self::assertFalse($policy->granted('alice', 'calendar', 'create'));
		self::assertFalse($policy->granted('alice', 'calendar', 'edit'));
	}

	/** @return void the admin levels of Calendar are the plain Read, Edit and Full progression */
	public function testAdminLevelsAreThePlainProgression(): void {
		$source = (string)file_get_contents(dirname(__DIR__, 4) . '/src/admin/access/levels/calendar.js');
		self::assertSame(1, preg_match('/catalog\.tiers\.calendar = (\[.*\])/', $source, $match));
		$tiers = json_decode(str_replace("'", '"', $match[1]), true, flags: JSON_THROW_ON_ERROR);
		self::assertSame([['read'], ['create', 'edit', 'move'], ['delete', 'transfer', 'availability']], $tiers);
	}
}
