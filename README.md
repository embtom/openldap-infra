# OpenLDAP Infrastructure

Deploy OpenLDAP and LDAP Account Manager (LAM) on Debian Trixie with Ansible,
rootless Podman, systemd Quadlet, and TLS.

## Install

The **controller** runs Ansible; the **target** runs OpenLDAP and LAM. They can
be the same Debian Trixie machine. Run the commands below from the controller
unless stated otherwise.

### 1. Prepare the machines

On a Debian Trixie controller, install the system prerequisites:

```sh
sudo apt update
sudo apt install git python3 python3-pip python3-venv python3-cryptography \
  ldap-utils openssh-client ca-certificates
```

On the Debian Trixie target, install rootless Podman and its dependencies:

```sh
sudo apt update
sudo apt install python3 python3-cryptography podman uidmap dbus-user-session \
  passt acl sudo
```

For a remote target, also install and enable an SSH server:

```sh
sudo apt install openssh-server
sudo systemctl enable --now ssh
```

The SSH user needs sudo access, and the controller must be able to reach it.
The target needs systemd, a working user bus, subordinate UID/GID mappings for
the service user, and network access to GHCR to pull images. Debian's `podman`
package includes the Quadlet generator. The playbook creates the service user
and enables lingering for it; it does not install Podman. The controller needs
network access to the Python package index and Ansible Galaxy.

Allow only the required network access: LDAP on TCP 389, LDAPS on TCP 636, and
LAM on TCP 8443 by default. The playbook sets the host-wide
`net.ipv4.ip_unprivileged_port_start` sysctl to allow rootless LDAP ports.

### 2. Install controller tools

Clone the repository and install the Python tools and Ansible collections:

```sh
git clone https://github.com/embtom/openldap-infra.git
cd openldap-infra
scripts/install-requirements
scripts/install-ansible
export PATH="$(python3 -m site --user-base)/bin:$PATH"
```

The first script installs `pipx` and `podman-compose` in the user's Python
environment using pip's `--break-system-packages` option. The second uses
`pipx` to install or upgrade `ansible-core`, `ansible-lint`, and `yamllint`,
installs the required Ansible collections, and adds the user-local bin
directory to `~/.bashrc` if needed. The `export` makes it available in the
current shell. If you set `PIPX_BIN_DIR`, also add that directory to `PATH`.

### 3. Configure the deployment

Run the interactive wizard:

```sh
python3 scripts/configure-openldap.py
```

It asks about GitLab and Samba, prompts for the LDAP administrator and service
bind passwords, and creates an encrypted Ansible Vault. Remember the Vault
password: deployment asks for it. The wizard writes
`ansible/inventories/group_vars/all/config.yml` and `vault.yml`; both are
Git-ignored. It asks before replacing existing files. Back them up before
reconfiguring, and never commit secrets.

Review the defaults before the first deployment. In particular, the default
base DN is `dc=embtom,dc=org`, and the default organization is `embtom`.
Override them in a separate inventory variable file, for example
`ansible/inventories/group_vars/all/site.yml`:

```yaml
openldap_config_base_dn: dc=example,dc=org
openldap_config_organization: Example
openldap_external_host: ldap.example.org
```

Replace these examples with your own values. The wizard does not set the base
DN or external hostname. The hostname must resolve from clients and match the
certificate; omit `openldap_external_host` only if the target's detected FQDN
is correct. Keep passwords in the Vault, not the site file.

For a remote deployment, set `ansible_user` for `remote` in
[`ansible/inventories/hosts.yml`](ansible/inventories/hosts.yml) or configure
the SSH user in your SSH client configuration. The inventory currently selects
`/usr/bin/python3.13` on both targets; change `ansible_python_interpreter` if
the target uses another path. Verify SSH connectivity and host keys before
deploying.

### 4. Deploy and verify

Choose **one** target:

```sh
# Local target
scripts/deploy --host localhost

# Remote target
scripts/deploy --host ldap.example.org
```

The script prompts for the target sudo password and Vault password. Images are
pulled from GHCR by default, using the latest versioned Git tag in the checkout
or `latest` when there is no versioned tag. For local image builds, set
`openldap_service_container_method` and/or
`ldap_account_manager_container_method` to `direct-build`; this also requires
Podman on the controller.

After deployment, verify LDAPS from the controller using the hostname in the
certificate:

```sh
scripts/test-openldap --host ldap.example.org
scripts/test-openldap-admin --host ldap.example.org --base-dn dc=example,dc=org
```

Substitute your actual hostname and base DN. The admin test prompts for the LDAP
administrator password. The tests use the controller's generated root CA by
default; see [Verification](#verification) for more checks. Install that root
CA in client trust stores before connecting other clients.

> **Destructive operations:** `scripts/deploy --recreate-data` deletes the
> OpenLDAP database. `scripts/deploy --recreate-all` also deletes generated
> configuration and schemas. Back up any data you need before using either.

### Installation troubleshooting

- If pipx rejects permissions on its home directory, remove group and other
  write access from the path named in its error (for example,
  `chmod g-w,o-w ~/.local/share/pipx`), provided it is not intentionally shared.
  Alternatively, set `PIPX_HOME` to a directory only you can change.
- If pipx reports that its **shared** pip is too old, follow its instruction to
  use a trusted local pip wheel at or above the required version, or select its
  supported uv backend. Upgrading the controller's user-installed pip alone
  does not necessarily upgrade pipx's shared environment.
- If `ansible-vault` is not found, add the user-local bin directory and any
  configured `PIPX_BIN_DIR` to the current shell's `PATH`.
- If the user-scope systemd bus is unavailable, check the service user's
  lingering and user manager on the target, for example
  `loginctl show-user openldap` and `systemctl status user@$(id -u openldap)`.
  Use the configured service user if it differs from `openldap`.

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
The default profile uses `cn=admin,<base DN>` as the administrator; sign in
with the LDAP administrator password chosen in the wizard.

The host data directory is mounted at `/var/lib/ldap-account-manager/data`
inside the container. `ldap_account_manager_log_destination` is a
**container path** and defaults to
`/var/lib/ldap-account-manager/data/lam.log`, corresponding to
`/srv/lam/data/lam.log` on the host. The entrypoint creates the file; it does
not need to be created manually.

To diagnose the default services on the target, run:

```sh
service_uid="$(id -u openldap)"
sudo -u openldap env XDG_RUNTIME_DIR="/run/user/$service_uid" \
  systemctl --user status openldap.service lam.service
sudo -u openldap env XDG_RUNTIME_DIR="/run/user/$service_uid" \
  journalctl --user -u lam.service -b -n 100 --no-pager
```

Use the configured service user if it differs from `openldap`.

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

Run the LDAP checks from the controller. Without `--host`, they use the
controller's FQDN. Pass the server's certificate hostname for a remote target,
and use `--ca-cert` if the CA is not in the default controller location. Scripts
support `--help`.

```sh
scripts/test-openldap
scripts/test-openldap-admin
scripts/test-openldap-schema
scripts/test-services-ldap
```

For a custom base DN, pass `--base-dn` to the admin and services checks and
`--bind-dn` to the services check. The defaults are specific to this
repository's example domain.

For example, to test a remote server with an explicitly specified CA:

```sh
scripts/test-openldap --host ldap.example.org --ca-cert /path/to/root-ca.crt
```

For GitLab integration, also run `scripts/test-gitlab-ldap`. Run
`scripts/ansible-lint` to validate the Ansible configuration.

To test the container images from this checkout, install Podman and
`podman-compose`, then run:

```sh
scripts/test-lam
```

This builds temporary LAM and OpenLDAP images and runs both container tests
and the member-picker integration test. To use existing local images or run
individual LAM tests instead:

```sh
scripts/test-lam all LAM_IMAGE OPENLDAP_IMAGE
scripts/test-lam container LAM_IMAGE
scripts/test-lam picker LAM_IMAGE OPENLDAP_IMAGE
```
