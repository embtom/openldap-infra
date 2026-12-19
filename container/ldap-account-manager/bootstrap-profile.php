#!/usr/bin/php
<?php

require_once '/usr/share/ldap-account-manager/lib/config.inc';

$profileName = getenv('LAM_PROFILE_NAME');
$serverUrl = getenv('LAM_SERVER_URL');
$baseDn = getenv('LAM_BASE_DN');
$logDestination = getenv('LAM_LOG_DESTINATION');

if ($profileName === false || $serverUrl === false || $baseDn === false || $logDestination === false) {
    fwrite(STDERR, "LAM profile settings are required.\n");
    exit(1);
}

$profileManager = new ServerProfilePersistenceManager();
$profile = $profileManager->loadProfile($profileName);
$profile->set_ServerURL($serverUrl);
$profile->setUseTLS('no');
$profile->set_Suffix('user', 'ou=People,' . $baseDn);
$profile->set_Suffix('group', 'ou=Groups,' . $baseDn);
$profile->set_Suffix('smbDomain', 'ou=Samba,' . $baseDn);
$profile->set_Adminstring('cn=admin,' . $baseDn);
$profile->setServerDisplayName('OpenLDAP');

$typeSettings = $profile->get_typeSettings();
if (in_array('group_access', $profile->get_ActiveTypes(), true)
    && ($typeSettings['modules_group_access'] ?? '') !== 'groupOfNames') {
    fwrite(STDERR, "LAM account type group_access is already in use.\n");
    exit(1);
}
if (in_array('serviceAccount', $profile->get_ActiveTypes(), true)
    && ($typeSettings['modules_serviceAccount'] ?? '') !== 'serviceBind') {
    fwrite(STDERR, "LAM account type serviceAccount is already in use.\n");
    exit(1);
}
$activeTypes = $profile->get_ActiveTypes();
if (!in_array('group_access', $activeTypes, true)) {
    $activeTypes[] = 'group_access';
}
if (!in_array('serviceAccount', $activeTypes, true)) {
    $activeTypes[] = 'serviceAccount';
}
$profile->set_ActiveTypes($activeTypes);
$typeSettings['modules_user'] = 'inetOrgPerson,posixAccount,shadowAccount,sambaSamAccount';
$typeSettings['modules_group'] = 'posixGroup,sambaGroupMapping';
$typeSettings['modules_group_access'] = 'groupOfNames';
$typeSettings['suffix_group_access'] = 'ou=Groups,' . $baseDn;
$typeSettings['attr_group_access'] = '#cn;#member;#description';
$typeSettings['customLabel_group_access'] = 'Access groups';
$typeSettings['modules_serviceAccount'] = 'serviceBind';
$typeSettings['suffix_serviceAccount'] = 'ou=Services,' . $baseDn;
$typeSettings['attr_serviceAccount'] = '#cn;#description';
$profile->set_typeSettings($typeSettings);

$moduleSettings = $profile->get_moduleSettings();
foreach ([
    'sambaSamAccount_lmHash',
    'sambaSamAccount_hideHomeDrive',
    'sambaSamAccount_hideHomePath',
    'sambaSamAccount_hideProfilePath',
    'sambaSamAccount_hideLogonScript',
    'sambaSamAccount_hideSambaPwdLastSet',
    'sambaSamAccount_hideWorkstations',
    'sambaSamAccount_hideLogonHours',
    'sambaSamAccount_hideTerminalServer',
] as $setting) {
    $moduleSettings[$setting] = ['false'];
}
$moduleSettings['sambaSamAccount_lmHash'] = ['yes'];
$moduleSettings['posixAccount_user_minUID'] = ['10000'];
$moduleSettings['posixAccount_user_maxUID'] = ['60000'];
$moduleSettings['posixGroup_group_minGID'] = ['10000'];
$moduleSettings['posixGroup_group_maxGID'] = ['60000'];
$moduleSettings['posixAccount_shells'] = [
    '/bin/bash',
    '/bin/sh',
    '/usr/bin/fish',
    '/usr/bin/zsh',
    '/usr/sbin/nologin',
];
$profile->set_moduleSettings($moduleSettings);

$profileManager->saveProfile($profile, $profileName);

$mainConfig = new LAMCfgMain();
$mainConfig->default = $profileName;
$mainConfig->logDestination = $logDestination;
$mainConfig->save();
