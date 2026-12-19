<?php

require_once '/usr/share/ldap-account-manager/lib/config.inc';

function checkPicker(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

class PickerTestConnection {
    public function __construct(private LDAP\Connection $connection) {
    }

    public function server(): LDAP\Connection {
        return $this->connection;
    }
}

$ldap = ldap_connect(getenv('LAM_SERVER_URL'));
ldap_set_option($ldap, LDAP_OPT_PROTOCOL_VERSION, 3);
checkPicker(ldap_bind($ldap, 'cn=admin,dc=example,dc=org', 'test-fixture-password'), 'LDAP bind failed');
$_SESSION['ldap'] = new PickerTestConnection($ldap);
$_SESSION['config'] = (new ServerProfilePersistenceManager())->loadProfile('lam');
$type = (new LAM\TYPES\TypeManager())->getConfiguredType('group_access');
$_SESSION['picker'] = new accountContainer($type, 'picker');
$_SESSION['picker']->dn_orig = 'cn=access,ou=Groups,dc=example,dc=org';
$_SESSION['picker']->initModules();
$module = $_SESSION['picker']->getAccountModule('groupOfNames');
$module->load_attributes([
    'objectClass' => ['groupOfNames'],
    'cn' => ['access'],
    'member' => ['cn=external,dc=elsewhere'],
]);

ob_start();
$module->display_html_members()->generateHTML('groupOfNames', [], [], false);
$html = ob_get_clean();
checkPicker(str_contains($html, 'uid=test,ou=People,dc=example,dc=org'), 'User must appear in picker');
checkPicker(str_contains($html, 'cn=example-bind,ou=Services,dc=example,dc=org'), 'Service account must appear in picker');
checkPicker(str_contains($html, 'cn=external,dc=elsewhere'), 'Existing external member must remain selectable');

$_POST = [
    'groupOfNames_picker_left' => '1',
    'groupOfNames_picker_2' => [
        'uid=test,ou=People,dc=example,dc=org',
        'cn=example-bind,ou=Services,dc=example,dc=org',
    ],
];
checkPicker($module->process_members() === [], 'Picker selection failed');
$changes = $module->save_attributes()['cn=access,ou=Groups,dc=example,dc=org']['modify'];
checkPicker(ldap_modify($ldap, 'cn=access,ou=Groups,dc=example,dc=org', $changes), 'Saving selected members failed');
$result = ldap_read($ldap, 'cn=access,ou=Groups,dc=example,dc=org', '(objectClass=*)', ['member']);
$entries = ldap_get_entries($ldap, $result);
checkPicker($entries[0]['member']['count'] === 3, 'Existing member and both selections must be saved');

$settings = $_SESSION['config']->get_typeSettings();
$settings['suffix_user'] = 'ou=missing,dc=example,dc=org';
$_SESSION['config']->set_typeSettings($settings);
ob_start();
$module->display_html_members()->generateHTML('groupOfNames', [], [], false);
$html = ob_get_clean();
checkPicker(str_contains($html, 'Unable to list all entries'), 'LDAP search failure must be visible');
checkPicker(count($module->getAttributes()['member']) === 3, 'LDAP search failure must preserve members');
echo "LAM LDAP member picker checks passed\n";
