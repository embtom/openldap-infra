# OpenLDAP Infrastructure

Deploy OpenLDAP and LDAP Account Manager (LAM) on Debian Trixie with Ansible,
rootless Podman, systemd Quadlet, and TLS.

## Setup

The controller needs Git, Python 3 with pip, and `ldapsearch` (provided by
`ldap-utils` on Debian). `scripts/install-requirements` installs `pipx`, which
`scripts/install-ansible` uses to install Ansible.

On the Ansible controller, install dependencies and create the configuration
and encrypted Vault:

```sh
scripts/install-requirements
scripts/install-ansible
python3 scripts/configure-openldap.py
```

The wizard writes settings to `ansible/inventories/group_vars/all/config.yml`
and passwords to `ansible/inventories/group_vars/all/vault.yml`. Keep
passwords out of version control. The target must be reachable over SSH for a
remote deployment and have the Python interpreter configured in
`ansible/inventories/hosts.yml`.

Deploy locally or to a remote host:

```sh
scripts/deploy --host localhost
scripts/deploy --host ldap.example.org
```

Deployments prompt for the Vault and sudo passwords. The LDAP and LAM images
are pulled from GHCR by default. `scripts/deploy` uses the latest versioned Git
tag in the checkout, or `latest` if none exists. For local builds, set the
relevant `openldap_service_container_method` or
`ldap_account_manager_container_method` to `direct-build`.

## Configuration and data

Set Ansible variables in inventory, for example in a YAML file under
`ansible/inventories/group_vars/all/`. Role defaults are documented in
[`ansible/roles/`](ansible/roles/); protect secrets with Ansible Vault.

OpenLDAP data, configuration, schemas, and TLS files default to
`/srv/openldap`; set `openldap_base_dir` to change this. LAM uses `/srv/lam`
for its configuration, data, and TLS files; set `ldap_account_manager_base_dir`
to change it independently. Individual directory variables can also be
overridden.

Changing a directory does not migrate its data. Back up and stop the affected
service, then copy its existing data to the new location before deploying.
For LAM, copy both configuration and data. Ansible regenerates OpenLDAP
configuration and schemas and deploys TLS files; it does not remove old files.
For existing OpenLDAP installations using `/var/lib/openldap`, migrate the
database to the new data directory or set `openldap_base_dir` to
`/var/lib/openldap` to retain the old paths.

Bootstrap entries are imported only when the LDAP database is first created.
Changing `openldap_config_base_dn` or enabling bootstrap accounts later does
not migrate an existing directory. Back up LDAP data and the controller's PKI
state at `~/.local/share/embtom/pki`, and protect its CA private keys.

The playbook derives the TLS hostname from the managed host. Set
`openldap_external_host` in inventory if clients use a different DNS name.
Clients must trust the generated root CA; see the
[PKI role documentation](ansible/roles/pki/README.md).

## LDAP Account Manager

LAM is available at `https://<host>:8443/` by default. Set
`ldap_account_manager_enabled: false` to disable it or
`ldap_account_manager_https_port` to change the host port.

The host data directory is mounted at `/var/lib/ldap-account-manager/data`
inside the container. `ldap_account_manager_log_destination` is a
**container path** and defaults to
`/var/lib/ldap-account-manager/data/lam.log`, corresponding to
`/srv/lam/data/lam.log` on the host. The entrypoint creates the file; it does
not need to be created manually.

To diagnose a failed LAM service, run as its service user on the target:

```sh
systemctl --user status lam
journalctl --user -u lam -b -n 100 --no-pager
```

## Optional integrations

- **GitLab:** Enable GitLab authentication in the configuration wizard for a
  new database. The default read-only bind account is
  `cn=gitlab-bind,ou=Services,<base DN>`; add permitted users as members of
  `cn=gitlab-users,ou=Groups,<base DN>`. Configure GitLab to use the same bind
  DN and password, the LDAP server's LDAPS hostname and root CA, and the access
  group as its required group. For an existing database, create the bind
  account and group separately and enable the `memberof` overlay.
- **Samba:** The wizard can bootstrap a Samba domain for a new database. Supply
  the domain name and SID reported by `net getdomainsid`.
- **SSSD:** After configuring OpenLDAP, run
  `python3 scripts/configure-sssd-client.py`, then
  `scripts/deploy-sssd-client --host <host>`. The wizard configures the LDAP
  hostname, search base, and bind DN independently of the OpenLDAP role and
  uses the services bind password from the Vault. The hostname must resolve
  from the client and match the LDAPS certificate; do not use the internal
  `openldap` container alias. The role installs the root CA from the controller
  and configures SSSD, NSS, and PAM.

## Verification

Run the LDAP checks from the controller. Use `--host` and `--ca-cert` for a
remote server or a non-default CA; scripts support `--help`.

```sh
scripts/test-openldap
scripts/test-openldap-admin
scripts/test-openldap-schema
scripts/test-services-ldap
```

For example, to test a remote server with an explicitly specified CA:

```sh
scripts/test-openldap --host ldap.example.org --ca-cert /path/to/root-ca.crt
```

For GitLab integration, also run `scripts/test-gitlab-ldap`. Run
`scripts/ansible-lint` to validate the Ansible configuration.
