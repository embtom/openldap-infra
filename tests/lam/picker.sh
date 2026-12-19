#!/bin/sh
set -eu

cp /usr/local/share/ldap-account-manager-config.cfg /var/lib/ldap-account-manager/config/config.cfg
cp /usr/local/share/ldap-account-manager-profile.conf /var/lib/ldap-account-manager/config/lam.conf
/usr/local/bin/ldap-account-manager-bootstrap-profile
php /test/test_lam_picker.php
