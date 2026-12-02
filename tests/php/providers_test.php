<?php
require_once(__DIR__ . '/_boot.php');
ob_start();

// provider_crud
$id = vcm_provider_save(array('name' => 'Privado', 'short' => 'priv', 'pattern' => '', 'notes' => ''));
check($id === 'p1' && count(vcm_providers()) === 1, 'provider created p1');
check(vcm_provider('p1')['short'] === 'PRIV', 'short upper-cased');
vcm_provider_save(array('id' => 'p1', 'name' => 'Privado', 'short' => 'PRIV', 'pattern' => '', 'notes' => 'two accounts'));
check(count(vcm_providers()) === 1 && vcm_provider('p1')['notes'] === 'two accounts', 'provider edited');
check(vcm_provider('p9') === null, 'unknown provider null');

// provider_short / provider_validate
$ok = array('name' => 'Mullvad', 'short' => 'MULL', 'pattern' => '', 'notes' => '');
check(vcm_provider_validate($ok) === array(), 'valid provider');
check(count(vcm_provider_validate(array_merge($ok, array('short' => 'P')))) === 1, 'short too short');
check(count(vcm_provider_validate(array_merge($ok, array('short' => 'PRIV')))) === 1, 'short duplicate');
check(count(vcm_provider_validate(array_merge($ok, array('short' => 'A-B')))) === 1, 'short bad char');
check(count(vcm_provider_validate(array_merge($ok, array('name' => '')))) === 1, 'empty name');
check(count(vcm_provider_validate(array_merge($ok, array('name' => 'Pri vado')))) === 1, 'name with space');
check(count(vcm_provider_validate(array_merge($ok, array('name' => 'privado')))) === 1, 'name duplicate ci');
check(vcm_provider_validate(array_merge(vcm_provider('p1'), array('notes' => 'x'))) === array(), 'own record not duplicate');
check(count(vcm_provider_validate(array_merge($ok, array('pattern' => '([')))) === 1, 'bad pattern');
check(vcm_provider_validate(array_merge($ok, array('pattern' => '/^(\w\w)-(\w+)/'))) === array(), 'good pattern');

// entry_crud_and_name
$e = array('provider' => 'p1', 'suffix' => 'Home', 'ovpn_user' => 'u', 'ovpn_pass' => 'secret');
check(vcm_entry_validate($e) === array(), 'valid entry');
$eid = vcm_entry_save($e);
check($eid === 'e1', 'entry e1');
check(vcm_entry_name(vcm_entry('e1')) === 'Privado_Home', 'entry name');
check(count(vcm_entries('p1')) === 1 && count(vcm_entries('p2')) === 0 && count(vcm_entries()) === 1, 'entries filter');
check(vcm_entry('e1')['warn_mode'] === 'off' && vcm_entry('e1')['last_vlans'] === '', 'entry defaults');

// entry_password_kept
vcm_entry_save(array_merge(vcm_entry('e1'), array('ovpn_pass' => '')));
check(vcm_entry('e1')['ovpn_pass'] === 'secret', 'empty password keeps stored');
vcm_entry_save(array_merge(vcm_entry('e1'), array('ovpn_pass' => 'new')));
check(vcm_entry('e1')['ovpn_pass'] === 'new', 'password changed');

// entry_validate
check(count(vcm_entry_validate(array_merge($e, array('suffix' => 'Home')))) === 1, 'entry name duplicate');
$e2 = array('provider' => 'p1', 'suffix' => 'Two');
check(count(vcm_entry_validate(array_merge($e2, array('provider' => 'p7')))) === 1, 'unknown provider');
check(count(vcm_entry_validate(array_merge($e2, array('suffix' => '')))) === 1, 'empty suffix');
check(count(vcm_entry_validate(array_merge($e2, array('suffix' => 'a b')))) === 1, 'bad suffix');
check(count(vcm_entry_validate(array_merge($e2, array('warn_mode' => 'days')))) === 1, 'days without warn_days');
check(vcm_entry_validate(array_merge($e2, array('warn_mode' => 'days', 'warn_days' => '30'))) === array(), 'days ok');
check(count(vcm_entry_validate(array_merge($e2, array('warn_mode' => 'date')))) === 1, 'date without expiry');
check(count(vcm_entry_validate(array_merge($e2, array('expiry_date' => '2026-02-30')))) === 1, 'invalid date');
check(vcm_entry_validate(array_merge($e2, array('warn_mode' => 'date', 'expiry_date' => '2027-01-31'))) === array(), 'date ok');
check(count(vcm_entry_validate(array_merge($e2, array('key_validity_days' => '-1')))) === 1, 'negative validity');
check(count(vcm_entry_validate(array_merge($e2, array('warn_mode' => 'x')))) === 1, 'bad warn mode');

// delete_blocked_while_used
check(count(vcm_provider_delete('p1')) === 1 && vcm_provider('p1') !== null, 'provider with entries not deleted');
vcm_list_set('tunnels', array(array('id' => 't1', 'entry' => 'e1')));
check(count(vcm_entry_delete('e1')) === 1 && vcm_entry('e1') !== null, 'entry with tunnels not deleted');
vcm_list_set('tunnels', array());
check(vcm_entry_delete('e1') === array() && vcm_entry('e1') === null, 'entry deleted');
check(vcm_provider_delete('p1') === array() && vcm_providers() === array(), 'provider deleted');
$o = ob_get_clean();
check(substr_count($o, 'WRITE_CONFIG:') >= 6, 'changes written');
