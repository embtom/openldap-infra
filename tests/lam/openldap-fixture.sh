#!/bin/sh
set -eu
mkdir -p /run/slapd /var/lib/ldap
cat > /tmp/slapd.conf <<EOF
include /etc/ldap/schema/core.schema
include /etc/ldap/schema/cosine.schema
include /etc/ldap/schema/inetorgperson.schema
pidfile /run/slapd/slapd.pid
modulepath /usr/lib/ldap
moduleload back_mdb
database mdb
suffix "dc=example,dc=org"
rootdn "cn=admin,dc=example,dc=org"
rootpw test-fixture-password
directory /var/lib/ldap
EOF
cat > /tmp/bootstrap.ldif <<EOF
dn: dc=example,dc=org
objectClass: dcObject
objectClass: organization
dc: example
o: Example

dn: ou=People,dc=example,dc=org
objectClass: organizationalUnit
ou: People

dn: ou=Groups,dc=example,dc=org
objectClass: organizationalUnit
ou: Groups

dn: ou=Services,dc=example,dc=org
objectClass: organizationalUnit
ou: Services

dn: uid=test,ou=People,dc=example,dc=org
objectClass: inetOrgPerson
uid: test
cn: Test User
sn: User

dn: cn=example-bind,ou=Services,dc=example,dc=org
objectClass: organizationalRole
objectClass: simpleSecurityObject
cn: example-bind
userPassword: test-fixture-password

dn: cn=access,ou=Groups,dc=example,dc=org
objectClass: groupOfNames
cn: access
member: cn=external,dc=elsewhere
EOF
slapadd -f /tmp/slapd.conf -l /tmp/bootstrap.ldif
exec slapd -d 0 -f /tmp/slapd.conf -h ldap:///
