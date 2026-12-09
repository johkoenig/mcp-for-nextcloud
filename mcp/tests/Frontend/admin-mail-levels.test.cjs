/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
/**
 * Tests of the Mail levels and tooltips of the admin page: src/admin/admin-levels.js gives Mail its own level names, and
 * src/admin/access/levels/mail.js also describes the seven Mail operations and warns before a Mail write is granted. The levels are None, Read, Modify, Draft and Send: Read covers accounts, folders, messages and both
 * attachment operations, Modify adds flags and moving, Draft adds drafts, Send adds sending, never Edit or Full: no level that existed before names a newer operation, and an operation without the ones before it stays a
 * custom choice.
 */
const { test } = require('node:test')
const assert = require('node:assert/strict')
const vm = require('./AdminContext.cjs')
const fs = require('node:fs')
const path = require('node:path')

const root = path.join(__dirname, '../..')
const plain = (value) => JSON.parse(JSON.stringify(value))

/**
 * The admin scripts run in one context, in the order the template loads them.
 *
 * @param {string[]} files scripts under src/admin/
 * @return {object} the context, with t() returning its source text
 */
function load(files) {
	const context = { t: (app, text) => text }
	for (const file of files) {
		vm.runInNewContext(require('./AdminManifest.cjs').script(file), context)
	}
	return context
}

/** @return {string[]} GrantCatalog::CATALOG['mail'], read from the PHP source */
function mailOperations() {
	const policy = require('./AdminTemplates.cjs').read(path.join(root, 'lib/Access/Grants/GrantCatalog.php'), 'utf8')
	const line = policy.match(/'mail' => \[([^\]]*)\]/)
	assert.ok(line, 'the Mail entry of GrantCatalog::CATALOG')
	return [...line[1].matchAll(/'([\w.]+)'/g)].map((match) => match[1])
}

test('Mail levels are None, Read, Modify, Draft and Send', () => {
	const Levels = load(['admin-levels.js']).McpAdminLevels
	const operations = mailOperations()
	assert.deepEqual(operations, ['read', 'read_attachments', 'save_attachments', 'flags', 'move', 'draft', 'send'])
	assert.deepEqual(plain(Levels.levels('mail', operations)), ['none', 'read', 'modify', 'draft', 'send'])
	assert.deepEqual(plain(Levels.operationsFor('mail', operations, 'read')), ['read', 'read_attachments', 'save_attachments'], 'Read covers both attachment operations')
	assert.deepEqual(plain(Levels.operationsFor('mail', operations, 'modify')), ['read', 'read_attachments', 'save_attachments', 'flags', 'move'], 'Modify never includes drafts')
	assert.deepEqual(plain(Levels.operationsFor('mail', operations, 'draft')), ['read', 'read_attachments', 'save_attachments', 'flags', 'move', 'draft'], 'Drafts never includes sending')
	assert.deepEqual(plain(Levels.operationsFor('mail', operations, 'send')), ['read', 'read_attachments', 'save_attachments', 'flags', 'move', 'draft', 'send'])
	const on = (ops) => Object.fromEntries(operations.map((operation) => [operation, ops.includes(operation)]))
	assert.equal(Levels.levelOf('mail', operations, on(['read'])), 'custom', 'read alone is a granular choice: the Read level also covers both attachment operations')
	assert.equal(Levels.levelOf('mail', operations, on(['read', 'read_attachments', 'save_attachments'])), 'read')
	assert.equal(Levels.levelOf('mail', operations, on(['read', 'read_attachments', 'save_attachments', 'flags', 'move'])), 'modify')
	assert.equal(Levels.levelOf('mail', operations, on(['read', 'read_attachments', 'save_attachments', 'flags', 'move', 'draft'])), 'draft')
	assert.equal(Levels.levelOf('mail', operations, on(operations)), 'send')
	assert.equal(Levels.levelOf('mail', operations, on(['read', 'flags'])), 'custom', 'flags alone is a granular choice')
	assert.equal(Levels.levelOf('mail', operations, on(['read', 'move'])), 'custom', 'moving alone is a granular choice')
	assert.equal(Levels.levelOf('mail', operations, on(['read', 'draft'])), 'custom', 'drafts alone is a granular choice')
	assert.equal(Levels.levelOf('mail', operations, on(['read', 'send'])), 'custom', 'sending alone is a granular choice')
	assert.equal(Levels.levelOf('mail', operations, on(['read', 'read_attachments'])), 'custom', 'one attachment operation alone is a granular choice')
	assert.equal(Levels.levelOf('mail', operations, on([])), 'none')
	assert.throws(() => Levels.operationsFor('mail', operations, 'full'), /Unknown level/)
})

test('a Mail policy stored before issue 76 keeps its level, and the folded operations start denied', () => {
	const Levels = load(['admin-levels.js']).McpAdminLevels
	const operations = mailOperations()
	const on = (ops) => Object.fromEntries(operations.map((operation) => [operation, ops.includes(operation)]))
	// A saved 'messages' grant now decides 'read'.
	assert.equal(Levels.levelOf('mail', operations, on(['read'])), 'custom', 'a saved messages grant alone is granular now')
	// A saved 'attachments' or 'save' grant now decides the matching attachment operation.
	assert.equal(Levels.levelOf('mail', operations, on(['read', 'read_attachments'])), 'custom', 'one attachment operation alone is granular')
	assert.equal(Levels.levelOf('mail', operations, on(['read', 'read_attachments', 'save_attachments'])), 'read', 'the old messages, attachments and save grants together are exactly Read')
	// The old flags and move decisions keep their level; the folded 'attach_files' and 'reply' start denied, so a policy
	// from before keeps Modify and gains neither Draft nor Send.
	assert.equal(Levels.levelOf('mail', operations, on(['read', 'read_attachments', 'save_attachments', 'flags', 'move'])), 'modify', 'a policy from before drafting keeps its modifying level')
	assert.equal(Levels.levelOf('mail', operations, on(['read', 'read_attachments', 'save_attachments', 'flags', 'move', 'draft'])), 'draft', 'a policy from before sending keeps its drafts level')
	for (const level of ['none', 'read', 'modify']) {
		assert.equal(plain(Levels.operationsFor('mail', operations, level)).includes('send'), false, level)
		assert.equal(plain(Levels.operationsFor('mail', operations, level)).includes('draft'), false, level)
	}
	assert.equal(plain(Levels.operationsFor('mail', operations, 'draft')).includes('send'), false, 'Draft never includes sending')
})

test('the Mail names apply only to the Mail tier count, and other modules keep the general names', () => {
	const Levels = load(['admin-levels.js']).McpAdminLevels
	assert.deepEqual(plain(Levels.tierNames('mail', 4)), ['read', 'modify', 'draft', 'send'])
	assert.equal(Levels.tierNames('mail', 3), null, 'a count that does not match falls back')
	assert.equal(Levels.tierNames('files', 3), null)
	assert.deepEqual(plain(Levels.levels('files', ['read', 'edit', 'share'])), ['none', 'read', 'edit', 'full'])
})

test('the Mail tooltips describe the seven operations and nothing else', () => {
	const Grants = load(['admin-levels.js']).McpAdminMailGrants
	assert.equal(Grants.operationHint('mail', 'read'), 'List mail accounts, folders and messages, without marking them read')
	assert.equal(Grants.operationHint('mail', 'read_attachments'), 'Read the text of attachments, never the files, without marking messages read; starts off')
	assert.equal(Grants.operationHint('mail', 'save_attachments'), 'Save one unchanged mail attachment to a new file in Files after a confirmed plan; requires Mail 5.10.11 or later; starts off')
	assert.equal(Grants.operationHint('mail', 'flags'), 'Mark messages read or unread and flag them, on the mail server, after a plan the user confirms; starts off')
	assert.equal(Grants.operationHint('mail', 'move'), 'Move messages to another folder of the same account, on the mail server, after a plan the user confirms; starts off')
	assert.equal(Grants.operationHint('mail', 'draft'), 'Create new drafts in the Drafts folder, never sent, including attachments from Files and a reply reference, after a plan the user confirms; starts off')
	assert.equal(Grants.operationHint('mail', 'send'), 'Send new messages or replies in a thread through the mail account, which cannot be undone, after a plan the user confirms; starts off')
	assert.equal(Grants.operationHint('mail', 'other'), null)
	assert.equal(Grants.operationHint('files', 'read'), null)
	const grants = require('./AdminManifest.cjs').script('admin-grants.js')
	assert.match(grants, /mailGrants\.operationHint\(module, operation\)/)
	const labels = require('./AdminManifest.cjs').fragment('admin/access/level-labels.js')
	assert.match(labels, /read: t\('mcp', 'Read'\)/)
	assert.match(labels, /modify: t\('mcp', 'Modify'\)/)
	assert.match(labels, /draft: t\('mcp', 'Draft'\)/)
	assert.match(labels, /send: t\('mcp', 'Send'\)/)
	for (const file of ['admin-groups.js', 'admin-inspector.js']) {
		assert.match(require('./AdminManifest.cjs').script(file), /read_attachments: t\('mcp', 'read attachments'\), flags: t\('mcp', 'flags'\), draft: t\('mcp', 'draft'\), save_attachments: t\('mcp', 'save attachments'\), send: t\('mcp', 'send'\)/, file)
	}
	const template = require('./AdminTemplates.cjs').read(path.join(root, 'templates/admin.php'), 'utf8')
	assert.equal(template.indexOf("'admin-level-names'"), -1, 'the level names live in the access levels (issue #21)')
	assert.equal(template.indexOf("'admin-mail-grants'"), -1, 'the Mail warnings live in src/admin/access/levels/mail.js')
	assert.ok(require('./AdminManifest.cjs').loadsBefore('admin/admin-levels.js', 'admin/admin-grants.js'), 'Mail tooltips load with the levels, before the grants')
})

test('granting a Mail write asks first, and only a Mail write does', () => {
	const asked = []
	const context = { t: (app, text) => text, confirm: (text) => { asked.push(text); return false } }
	vm.runInNewContext(require('./AdminManifest.cjs').script('admin-levels.js'), context)
	const Grants = context.McpAdminMailGrants
	assert.deepEqual(plain(Grants.WRITE_OPERATIONS), ['flags', 'move', 'draft', 'send', 'save_attachments'])
	assert.equal(Grants.writeWarning([{ module: 'mail', operation: 'read' }, { module: 'mail', operation: 'read_attachments' }, { module: 'files', operation: 'edit' }]), null)
	assert.match(Grants.writeWarning([{ module: 'mail', operation: 'flags' }]), /hidden instructions/)
	assert.match(Grants.writeWarning([{ module: 'mail', operation: 'move' }]), /move them to other folders/)
	assert.match(Grants.writeWarning([{ module: 'mail', operation: 'draft' }]), /copy readable Files into mail drafts/)
	assert.match(Grants.writeWarning([{ module: 'mail', operation: 'send' }]), /send messages, which cannot be undone/)
	assert.match(Grants.writeWarning([{ module: 'mail', operation: 'save_attachments' }]), /attachment bytes into Files/)
	assert.equal(Grants.writeWarning([{ module: 'files', operation: 'move' }]), null, 'only the Mail move is a Mail write')
	assert.equal(Grants.confirmWrites([{ module: 'mail', operation: 'read' }]), true)
	assert.deepEqual(asked, [], 'no question for a read')
	assert.equal(Grants.confirmWrites([{ module: 'mail', operation: 'flags' }]), false, 'refused when the administrator says no')
	assert.equal(Grants.confirmWrites([{ module: 'mail', operation: 'move' }]), false)
	assert.equal(Grants.confirmWrites([{ module: 'mail', operation: 'draft' }]), false)
	assert.equal(Grants.confirmWrites([{ module: 'mail', operation: 'send' }]), false)
	assert.equal(Grants.confirmWrites([{ module: 'mail', operation: 'save_attachments' }]), false)
	assert.equal(asked.length, 5)
})

test('every way of granting asks before a Mail write: matrix cell, bulk, popover and group policy', () => {
	const read = (file) => require('./AdminManifest.cjs').script(file)
	assert.match(read('admin-grants.js'), /mailGrants\.confirmWrites\(\[\{ module, operation: body\.operation \}\]\)/, 'matrix cell')
	assert.match(read('admin-grants.js'), /mailGrants\.writeWarning\(plan\.changes\.filter/, 'bulk change')
	assert.match(read('admin-level-popover.js'), /mailGrants\.confirmWrites\(commands\.filter\(\(command\) => command\.state === 'allow'\)\)/, 'popover')
	assert.match(read('admin-groups.js'), /action === 'save' && window\.OCA\.Mcp\.Admin\.mailGrants && !window\.OCA\.Mcp\.Admin\.mailGrants\.confirmWrites\(/, 'group policy')
})

test('no Mail level below Send grants sending, and no level below Draft grants drafts', () => {
	const ctx = load(['admin-levels.js'])
	const Levels = ctx.McpAdminLevels
	const ops = mailOperations()
	for (const level of ['none', 'read', 'modify']) {
		const granted = plain(Levels.operationsFor('mail', ops, level))
		assert.equal(granted.includes('draft'), false, level)
		assert.equal(granted.includes('send'), false, level)
	}
	assert.equal(plain(Levels.operationsFor('mail', ops, 'draft')).includes('draft'), true)
	assert.equal(plain(Levels.operationsFor('mail', ops, 'draft')).includes('send'), false)
	assert.equal(plain(Levels.operationsFor('mail', ops, 'send')).includes('send'), true)
	assert.match(ctx.McpAdminMailGrants.writeWarning([{ module: 'mail', operation: 'send' }]), /hidden instructions/, 'sending is a warned write')
})
