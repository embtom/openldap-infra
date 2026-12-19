<?php

require_once '/usr/share/ldap-account-manager/lib/config.inc';

function check(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$profile = (new ServerProfilePersistenceManager())->loadProfile(getenv('LAM_PROFILE_NAME'));
$_SESSION['config'] = $profile;
$settings = $profile->get_typeSettings();
check(count(array_keys($profile->get_ActiveTypes(), 'group_access', true)) === 1, 'Access type must be active exactly once');
check($settings['modules_group'] === 'posixGroup,sambaGroupMapping', 'Unix type must not include access module');
check($settings['modules_group_access'] === 'groupOfNames', 'Access type must use only its own base module');
check($settings['suffix_group_access'] === 'ou=Groups,' . getenv('LAM_BASE_DN'), 'Wrong access suffix');
check(in_array('group_other', $profile->get_ActiveTypes(), true)
    && $settings['modules_group_other'] === 'posixGroup', 'Unrelated group type must be preserved');
check(count(array_keys($profile->get_ActiveTypes(), 'serviceAccount', true)) === 1, 'Service type must be active exactly once');
check($settings['modules_serviceAccount'] === 'serviceBind', 'Service type must use the bind module');
check($settings['suffix_serviceAccount'] === 'ou=Services,' . getenv('LAM_BASE_DN'), 'Wrong service account suffix');
check(in_array('serviceAccount', LAM\TYPES\getTypes(), true), 'Service type must be discoverable');
check(in_array('serviceBind', getAvailableModules('serviceAccount'), true), 'Bind module must be discoverable');

$types = new LAM\TYPES\TypeManager($profile);
foreach (['group', 'group_access'] as $typeId) {
    $type = $types->getConfiguredType($typeId);
    $_SESSION[$typeId] = new accountContainer($type, $typeId);
    $_SESSION[$typeId]->isNewAccount = true;
    $_SESSION[$typeId]->initModules();
}

$unix = $_SESSION['group']->getAccountModule('posixGroup');
check($unix->is_base_module(), 'POSIX module must be a base module');
check($unix->getAttributes()['objectClass'] === ['posixGroup'], 'New Unix group must only have posixGroup');
check($_SESSION['group']->getAccountModule('groupOfNames') === null, 'Unix groups must not load access module');

$access = $_SESSION['group_access']->getAccountModule('groupOfNames');
check($access->is_base_module(), 'Access module must be a base module');
check($access->getAttributes()['objectClass'] === ['groupOfNames'], 'New access group must only have groupOfNames');
$access->display_html_attributes();
$_POST = [
    'cn' => 'test-access',
    'description' => 'Access',
    'groupOfNames_members' => " cn=admin,dc=example,dc=org \ncn=admin,dc=example,dc=org\n",
];
check($access->process_attributes() === [], 'Valid access group must process successfully');
check($access->module_complete(), 'Valid access group must be complete');
$saved = $access->save_attributes()['']['modify'];
check($saved['objectClass'] === ['groupOfNames'], 'Saved access group must not contain posixGroup');
check($saved['cn'] === ['test-access'], 'Access group name must be saved');
check($saved['member'] === ['cn=admin,dc=example,dc=org'], 'Member DNs must be trimmed and deduplicated');

$access->load_attributes($saved);
$_POST['description'] = '';
$_POST['groupOfNames_members'] = '';
check($access->process_attributes() === [], 'Empty member list must be accepted');
check($access->module_complete(), 'An empty access group must be complete');
$empty = $access->save_attributes()['']['modify'];
check($empty['member'] === ['cn=lam-empty-group-placeholder'], 'Empty group must use the placeholder');
check($empty['description'] === [], 'Cleared description must be removed');

$access->load_attributes(array_merge($saved, ['member' => $empty['member']]));
ob_start();
$access->display_html_attributes()->generateHTML('groupOfNames', [], [], false);
$html = ob_get_clean();
check(!str_contains($html, 'lam-empty-group-placeholder'), 'Placeholder must not appear in the member field');
$_POST['groupOfNames_members'] = "CN=LAM-EMPTY-GROUP-PLACEHOLDER\ncn=other,dc=example,dc=org";
check($access->process_attributes() === [], 'Replacement member must be accepted');
$changed = $access->save_attributes()['']['modify'];
check($changed['member'] === ['cn=other,dc=example,dc=org'], 'Real member must replace placeholder');
check($changed['description'] === [], 'Cleared description must be removed');
ob_start();
$access->display_html_attributes()->generateHTML('groupOfNames', [], [], false);
$html = ob_get_clean();
check(str_contains($html, 'cn=other,dc=example,dc=org'), 'Real member must appear in the member field');
$_POST['cn'] = '0';
check($access->process_attributes() === [] && $access->module_complete(), 'Numeric group name must be accepted');

$_SESSION['new_access'] = new accountContainer($types->getConfiguredType('group_access'), 'new_access');
$_SESSION['new_access']->isNewAccount = true;
$_SESSION['new_access']->initModules();
$newAccess = $_SESSION['new_access']->getAccountModule('groupOfNames');
$_POST = ['cn' => 'empty', 'groupOfNames_members' => ''];
check($newAccess->process_attributes() === [] && $newAccess->module_complete(), 'New empty group must be accepted');
check($newAccess->save_attributes()['']['modify']['member'] === ['cn=lam-empty-group-placeholder'], 'New empty group must be saved with placeholder');
$_POST = [
    'groupOfNames_picker_left' => '1',
    'groupOfNames_picker_2' => ['cn=example-bind,ou=Services,dc=example,dc=org', 'uid=test,ou=People,dc=example,dc=org'],
];
check($newAccess->process_members() === [], 'Picker must add service accounts and users');
check($newAccess->getAttributes()['member'] === $_POST['groupOfNames_picker_2'], 'Adding members must remove the placeholder');
$_POST['groupOfNames_picker_2'] = ['CN=EXAMPLE-BIND,ou=Services,dc=example,dc=org'];
check($newAccess->process_members() === [] && count($newAccess->getAttributes()['member']) === 2, 'Picker must not add case-only duplicates');
$_POST = ['groupOfNames_picker_right' => '1', 'groupOfNames_picker_1' => ['UID=test,ou=People,dc=example,dc=org']];
check($newAccess->process_members() === [], 'Picker must remove selected members');
check($newAccess->getAttributes()['member'] === ['cn=example-bind,ou=Services,dc=example,dc=org'], 'Picker must preserve unselected members');
$_POST['groupOfNames_picker_1'] = ['cn=example-bind,ou=Services,dc=example,dc=org'];
check($newAccess->process_members() === [], 'Picker must remove the last member');
check($newAccess->getAttributes()['member'] === ['cn=lam-empty-group-placeholder'], 'Removing the last member must restore the placeholder');
$_POST = ['groupOfNames_picker_left' => '1', 'groupOfNames_picker_2' => [['bad input']]];
check($newAccess->process_members() !== [], 'Picker must reject malformed selections');
check($newAccess->getAttributes()['member'] === ['cn=lam-empty-group-placeholder'], 'Invalid selection must not modify members');

$serviceType = $types->getConfiguredType('serviceAccount');
$_SESSION['service'] = new accountContainer($serviceType, 'service');
$_SESSION['service']->isNewAccount = true;
$_SESSION['service']->initModules();
$service = $_SESSION['service']->getAccountModule('serviceBind');
check($service->is_base_module() && $service->managesPasswordAttributes(), 'Service module must support password changes');
check($service->get_ldap_filter('serviceAccount')['or'] === '(&(objectClass=organizationalRole)(objectClass=simpleSecurityObject))', 'Service list must filter bind accounts');
$_POST = ['cn' => 'example-bind', 'description' => 'Example service'];
check($service->process_attributes() === [] && !$service->module_complete(), 'New service account must require a password');
check($service->passwordChangeRequested('', ['serviceBind'], false) !== [], 'Empty password must be rejected');
check($service->passwordChangeRequested('FixturePassword!123', [], false) === [], 'Unselected module must ignore password');
check(!$service->module_complete(), 'Unselected module must not set password');
$result = $_SESSION['service']->setNewPassword([
    'password1' => 'FixturePassword!123',
    'password2' => 'FixturePassword!123',
    'random' => 'false',
    'modules' => ['password_cb_serviceBind'],
]);
check($result['errorsOccurred'] === 'false' && $service->module_complete(), 'Password dialog must set service password');
$serviceSaved = $service->save_attributes()['']['modify'];
check($serviceSaved['objectClass'] === ['organizationalRole', 'simpleSecurityObject'], 'Service must use bind account object classes');
$hash = $serviceSaved['userPassword'][0];
check(str_starts_with($hash, '{CRYPT}$6$') && hash_equals(substr($hash, 7), crypt('FixturePassword!123', substr($hash, 7))), 'Service password must be hashed');
$service->load_attributes($serviceSaved);
$_SESSION['service']->isNewAccount = false;
$_POST = ['cn' => 'example-bind', 'description' => 'Updated'];
check($service->process_attributes() === [] && $service->module_complete(), 'Existing service must remain editable without password reset');
$serviceChanged = $service->save_attributes()['']['modify'];
check(!isset($serviceChanged['userPassword']), 'Editing description must preserve the password');
check($service->passwordChangeRequested('AnotherFixturePassword!456', ['serviceBind'], false) === [], 'Existing password must be changeable');
check(isset($service->save_attributes()['']['modify']['userPassword']), 'Password change must be saved');
$_SESSION['service_copy'] = new accountContainer($serviceType, 'service_copy');
$_SESSION['service_copy']->isNewAccount = true;
$_SESSION['service_copy']->initModules();
$serviceCopy = $_SESSION['service_copy']->getAccountModule('serviceBind');
$serviceCopy->loadAttributesFromAccountCopy($serviceSaved);
check(!isset($serviceCopy->getAttributes()['userPassword']) && !$serviceCopy->module_complete(), 'Copy must not reuse the original password');

echo "LAM group and service account checks passed\n";
