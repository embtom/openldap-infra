# OpenLDAP Infrastructure

**Reproducible OpenLDAP infrastructure with Ansible, rootless Podman and systemd.**

Deploy a complete LDAP identity service on Debian Trixie with TLS, custom
schemas, LDAP Account Manager, GitLab LDAP integration and optional Samba
support, without a rootful container runtime.

[![CI](https://github.com/embtom/openldap-infra/actions/workflows/ci.yml/badge.svg)](https://github.com/embtom/openldap-infra/actions/workflows/ci.yml)
[![Latest release](https://img.shields.io/github/v/release/embtom/openldap-infra)](https://github.com/embtom/openldap-infra/releases)

## Architecture

```mermaid
flowchart TD
   ansible[Ansible] --> pki[PKI]
   ansible --> configuration[Configuration]
   pki --> quadlet[Quadlet]
   configuration --> quadlet
   quadlet --> systemd[systemd]
   systemd --> podman[rootless Podman]
   podman --> openldap[OpenLDAP]
   openldap --> gitlab[GitLab]
   openldap --> samba[Samba]
   openldap --> linux[Linux/SSSD]
   lam[LDAP Account Manager] --> openldap[OpenLDAP]
```

The infrastructure is intentionally built from standard Linux components:

- **Ansible** manages configuration and deployment.
- **Podman** provides rootless containers.
- **Quadlet** integrates containers with systemd.
- **OpenLDAP** provides the directory service.
- **PKI** provides trusted TLS certificates.
- **LDAP Account Manager** provides a web administration interface.
- **GitLab LDAP integration** provides group-based GitLab access control.
- **Samba schema support** allows the directory to be used as part of a Samba environment.
- **Custom schemas** can be deployed without modifying the container image.
- **Ansible Vault** protects deployment credentials and LDAP passwords.

## What You Get

- TLS-enabled OpenLDAP
- Rootless Podman containers
- Ansible-based deployment
- systemd/Quadlet service management
- LDAP Account Manager
- GitLab LDAP authentication and group-based access control
- Linux/SSSD schema support
- Optional Samba schema and domain bootstrap
- Integrated local PKI
- LDAP and schema integration tests
- Published GHCR images
- Optional local container builds
- Ansible Vault support for credentials

## Quick Start

Install the required Python and Ansible dependencies:

```sh
scripts/install-requirements
scripts/install-ansible
```

Create the local configuration and encrypted Vault:

```sh
python3 scripts/configure-openldap.py
```

The configuration wizard asks whether GitLab LDAP authentication should be
enabled, creates a general services bind account, and writes the local
inventory configuration.

Deploy the complete stack locally:

```sh
scripts/deploy --host localhost
```

To deploy to a remote host, replace `localhost` with its SSH name or address:

```sh
scripts/deploy --host ldap.example.org
```

Verify the LDAP service, administrator bind, and active schema:

```sh
./scripts/test-openldap
./scripts/test-openldap-admin
./scripts/test-openldap-schema
./scripts/test-services-ldap
```

When GitLab LDAP is enabled, also run:

```sh
./scripts/test-gitlab-ldap
```

LDAP Account Manager is available at `https://localhost:8443/` by default.
The exact host, port, and CA certificate can be changed through the Ansible
inventory.

## VS Code Tasks

Run `Tasks: Run Task` from the Command Palette, then choose an `ansible:` task.
Tasks that deploy prompt for the SSH host (default: `localhost`); the tagged
deployment also prompts for `openldap`, `config`, `service`, or
`ldap-account-manager`.

| Task | Command | Use |
| --- | --- | --- |
| `ansible: install` | `scripts/install-requirements && scripts/install-ansible` | Install the Python and Ansible dependencies once. |
| `ansible: lint` | `scripts/ansible-lint` | Check the Ansible code before deployment. |
| `ansible: configure OpenLDAP` | `python3 scripts/configure-openldap.py` | Create the local configuration and encrypted Vault. Run before the first deployment. |
| `ansible: run all roles` | `scripts/deploy --host <host>` | Build or obtain images, configure OpenLDAP, and start all enabled services. |
| `ansible: configure SSSD client` | `python3 scripts/configure-sssd-client.py` | Create the local SSSD client configuration. Run before the first SSSD client deployment. |
| `ansible: deploy SSSD client` | `scripts/deploy-sssd-client --host <host>` | Configure SSSD on the target host to authenticate against OpenLDAP. |
| `ansible: run by tag` | `scripts/deploy --host <host> --tag <tag>` | Deploy only one area while iterating. |
| `ansible: recreate OpenLDAP database` | `scripts/deploy --host <host> --tag config,service --recreate-data` | Delete only LDAP data, then initialize a fresh database. Destructive. |
| `ansible: fully recreate OpenLDAP` | `scripts/deploy --host <host> --tag config,service --recreate-all` | Delete LDAP data, generated configuration, and schemas before redeploying. Destructive. |

The configuration task asks whether to enable GitLab LDAP authentication. It
writes non-secret settings to `ansible/inventories/group_vars/all/config.yml`
and passwords to the encrypted, Git-ignored
`ansible/inventories/group_vars/all/vault.yml`. Deployments prompt for the
Vault and sudo passwords; LDAP passwords are never command-line arguments.

## Container Images

By default, the `openldap_service` and `ldap_account_manager` roles pull their
published GHCR images. The generated Quadlets use `Pull=always`:

```yaml
openldap_service_container_method: image-pull
ldap_account_manager_container_method: image-pull
```

### Image Versions

Deployments use `latest` by default. From a Git release tag, `scripts/deploy`
automatically uses the matching image tag; set `openldap_infra_image_tag` in
inventory to pin another version. Pinned image versions are recommended for
reproducible deployments.

The published images are:

```text
ghcr.io/embtom/openldap-infra/openldap:<tag>
ghcr.io/embtom/openldap-infra/ldap-account-manager:<tag>
```

To build from the local checkout instead, set either role's
`*_container_method` to `direct-build`. The image is then built on the Ansible
controller, transferred into the service user's rootless Podman storage, and
the Quadlet uses `Pull=never`.

## Data and Lifecycle

OpenLDAP data lives in `/srv/openldap/data` by default. Set `openldap_base_dir`
in inventory to change the common base directory for data, configuration,
schemas, and TLS files; individual directory variables can still be overridden.
Bootstrap entries are imported only for a new database. A changed
`openldap_config_base_dn` requires an LDAP
data migration, not a restart. Export and transform all DN-valued data before
importing it into a new directory. For disposable data, use the database-reset
task above. The complete-reset task additionally removes generated
configuration and schemas; TLS material and the service user remain.

For an existing installation using the former `/var/lib/openldap` defaults,
back up the database, stop OpenLDAP, and copy its data before deploying the new
defaults. For the default service user and name, run on the LDAP host:

```sh
sudo runuser -u openldap -- env XDG_RUNTIME_DIR="/run/user/$(id -u openldap)" \
  systemctl --user stop openldap.service
sudo mkdir -p /srv/openldap
sudo cp -aT /var/lib/openldap/data /srv/openldap/data
```

Ansible regenerates the configuration and schemas and deploys TLS files at the
new locations. The old files are not removed automatically. The deployment
refuses to start with the base directory's data path if the old database exists
but has not been copied. For a different `openldap_base_dir`, replace
`/srv/openldap` in the commands above with that directory. Alternatively, set
`openldap_base_dir: /var/lib/openldap` to keep the old paths. The purge script
does not read Ansible inventory; pass the four directory paths explicitly if
they differ from its `/srv/openldap` defaults.

## GitLab LDAP Authentication

GitLab access is controlled with a dedicated `groupOfNames` group. The
`memberof` overlay adds a computed `memberOf` attribute to users listed in a
group, which GitLab uses in its LDAP user filter.

GitLab LDAP integration is disabled by default. The configuration script can
enable it, or set these inventory variables explicitly before initializing a
new directory:

```yaml
openldap_config_gitlab:
  enabled: true
  memberof_enabled: true
  bind_cn: gitlab-bind
```

The GitLab bind password is stored in the local Ansible Vault as
`openldap_config_gitlab_bind_password`.

This creates the following entries under the configured base DN:

```text
cn=gitlab-bind,ou=Services,<base DN>
cn=gitlab-users,ou=Groups,<base DN>
```

`gitlab-bind` is the read-only account GitLab uses for LDAP searches. Keep its
password in Ansible Vault or another secret source. `gitlab-users` is the
access group; add each permitted person as a `member`, for example:

```ldif
dn: cn=gitlab-users,ou=Groups,dc=embtom,dc=org
changetype: modify
add: member
member: uid=alice,ou=People,dc=embtom,dc=org
```

The user's resulting `memberOf` value is:

```text
cn=gitlab-users,ou=Groups,dc=embtom,dc=org
```

The GitLab service must use the same bind account, password, group DN, and the
OpenLDAP server's root CA. Configure the corresponding
`gitlab_service_ldap_*` variables in the `gitlab-infra` inventory: enable LDAP,
use the OpenLDAP DNS name on LDAPS port `636`, set `simple_tls`, enable
certificate verification, and set
`gitlab_service_ldap_required_group_dn` to the `gitlab-users` DN.

GitLab bootstrap LDIF is imported only when OpenLDAP creates an empty database.
Enabling these values does not alter an existing directory. For an existing
database, create the bind account and group separately, add authorized members,
then enable the `memberof` overlay before deploying GitLab.

## Services LDAP Bind Account

OpenLDAP creates a dedicated, read-only LDAP search account for services such
as SSSD when it initializes a new directory:

```yaml
openldap_config_services:
  bind_cn: services-bind
```

Store `openldap_config_services_bind_password` in the local Ansible Vault.
This creates `cn=services-bind,ou=Services,<base DN>`, which can be configured
as SSSD's `ldap_default_bind_dn` or used by another service. As with the other
bootstrap data, this account is not added to an existing database.

## Samba Domain

Samba schema support is enabled by default, but a Samba domain is optional. The
configuration task can bootstrap one for a new database. Provide the domain name
and the domain SID reported by the Samba server with `net getdomainsid`; LAM
then uses the `sambaDomain` entry to create Samba users and groups. Enabling
this feature does not modify an existing database.

## SSSD Client

The `sssd_client` role configures Linux hosts to authenticate against
OpenLDAP through SSSD, either on the same host as OpenLDAP or on a separate
(including remote) host.

Create the local SSSD client configuration:

```sh
python3 scripts/configure-sssd-client.py
```

The wizard asks for `sssd_client_ldap_host`, the LDAP server's DNS hostname.
This value **must**:

- be resolvable from the SSSD client host (same-host deployments need a
  hostname that resolves locally, for example via `/etc/hosts` or DNS;
  remote deployments need a hostname resolvable over the network/routing
  used to reach the LDAP host), and
- match the Common Name or a Subject Alternative Name on the LDAPS
  certificate configured for OpenLDAP (`openldap_external_host`), since SSSD
  verifies the server certificate.

Do not use the `openldap` Podman-network alias here: it only resolves
container-to-container inside OpenLDAP's own Podman network, not on the SSSD
client host. Unlike the GitLab LDAP integration, this role also must not use
`host-gateway`, which is a Podman container networking feature, not a
general-purpose host-side LDAP address.

The wizard writes non-secret SSSD settings and a reference to
`openldap_config_services_bind_password` to
`ansible/inventories/group_vars/all/sssd-client.yml`. The password remains in
the encrypted Vault created by `scripts/configure-openldap.py`. The role
derives the connection URI as
`sssd_client_ldap_uri: "ldaps://{{ sssd_client_ldap_host }}"`; override
`sssd_client_ldap_uri` directly only for advanced setups (for example, a
non-standard port or multiple LDAP URIs).

Deploy the SSSD client:

```sh
scripts/deploy-sssd-client --host <host>
```

The client also needs to trust the LDAP server's root CA certificate, which
the role installs from `sssd_client_ca_certificate_source` on the Ansible
controller.
It also appends `sss` to the `passwd` and `group` databases in
`/etc/nsswitch.conf`, preserving the host's existing NSS sources so LDAP
identities are available to account lookup. It enables the SSSD PAM profile
as well, so graphical display managers and other PAM services authenticate
LDAP users through SSSD. A home directory is created for an LDAP user on
their first successful login by default. The SSSD NSS and PAM responders use
systemd socket activation.

## Test LDAP

Query the root DSE and verify that the service responds with its configured
base DN:

```sh
./scripts/test-openldap
```

The test connects through LDAPS on port 636 by default and verifies the server
certificate against the PKI root CA at
`~/.local/share/embtom/pki/certs/root-ca.crt`.
For a remote server, non-default port, or root CA stored elsewhere, specify the
target explicitly:

```sh
./scripts/test-openldap --host ldap.example.org --ca-cert /path/to/root-ca.crt
```

To test unencrypted LDAP on port 389, select the LDAP protocol explicitly:

```sh
./scripts/test-openldap --protocol ldap
```

Verify the GitLab LDAP integration, including the bind account, access group,
and users that pass the `memberOf` access filter:

```sh
./scripts/test-gitlab-ldap
```

The script prompts once for the GitLab bind password and does not modify LDAP.

Print the active schema as published by the LDAP server:

```sh
./scripts/test-openldap-schema
```

The script resolves the server's `subschemaSubentry` and prints its active
attribute types, object classes, LDAP syntaxes, and matching rules. It accepts
the same `--host`, `--protocol`, `--port`, and `--ca-cert` options as
`test-openldap`. Pass `--raw` to print the complete schema entry as LDIF.

Show the active Linux/SSSD, person, and Samba capabilities with their
available object classes and attributes:

```sh
./scripts/test-openldap-enabled-schemas
```

## LDAP Account Manager

The deployment also builds and runs LDAP Account Manager as a separate,
rootless Podman Quadlet service. Its locally built image tag is
`localhost/ldap-account-manager:trixie`, and the web interface is available
on port `8443` by default.

```text
https://localhost:8443/
```

LAM configuration and runtime data persist under `/var/lib/ldap-account-manager`.
Set `ldap_account_manager_enabled: false` to skip this service, or override
`ldap_account_manager_https_port` for a different HTTPS host port.

LAM connects to OpenLDAP using verified LDAPS on the private `ldap-services`
network. The OpenLDAP certificate includes the internal `openldap` DNS alias,
and the LAM role installs the deployment root CA in its persistent
configuration directory.

LAM writes application logs to `/var/lib/ldap-account-manager/data/lam.log`. Its entrypoint
forwards new log lines to standard error, which Podman captures in the system
journal. View them with `sudo journalctl CONTAINER_NAME=lam`.

Test an authenticated administrator bind and list the configured directory:

```sh
./scripts/test-openldap-admin
```

The script prompts for the administrator password. Use `--base-dn` when the
deployment does not use the default `dc=embtom,dc=org` base DN.

## Directory Structure

The initial directory uses `dc=embtom,dc=org` and creates these organizational
units:

```text
ou=People
ou=Groups
ou=Services
ou=Computers
ou=Samba
```

The configuration includes indexes for POSIX accounts and groups. The initial
access controls permit password authentication for
anonymous clients, password changes by account owners, and directory reads by
authenticated users. The LDAP administrator has full access.

## Custom Schemas

Declare custom schema files with the `openldap_config` role in the inventory.
Ansible writes them to
`/srv/openldap/schema`, and the Quadlet mounts that directory read-only at
`/etc/ldap/custom-schema`. The generated `slapd.conf` includes every
`*.schema` file there.

```yaml
openldap_config_schemas:
  - filename: example.schema
    content: |
      attributetype ( 1.3.6.1.4.1.99999.1.1
        NAME 'exampleIdentifier'
        DESC 'Example identifier'
        EQUALITY caseIgnoreMatch
        SUBSTR caseIgnoreSubstringsMatch
        SYNTAX 1.3.6.1.4.1.1466.115.121.1.15 )
```

## TLS and PKI

To publish LDAPS on port `636`, enable TLS and set the DNS name clients use to
reach the LDAP server:

```yaml
openldap_config_tls_enabled: true
openldap_external_host: ldap.example.org
```

The `pki` role creates host- and service-specific TLS artifacts, such as
`ldap.example.org-openldap-fullchain.crt`, on the Ansible controller. The
service role deploys them to the LDAP host and permits its rootless user to
bind ports from 389 onward through
`net.ipv4.ip_unprivileged_port_start`.

## Configuration Reference

Set role variables in inventory or through Ansible Vault. Values shown below
are defaults. Do not store passwords in version control.

### OpenLDAP Configuration

| Variable | Default | Purpose |
| --- | --- | --- |
| `openldap_base_dir` | `/srv/openldap` | Common host directory for OpenLDAP data, configuration, schemas, and TLS. |
| `openldap_config_user` | `openldap` | Linux account that owns OpenLDAP configuration and data. |
| `openldap_config_service_name` | `openldap` | Rootless systemd and container service name. |
| `openldap_config_base_dn` | `dc=embtom,dc=org` | LDAP directory suffix. Changing it is a data migration. |
| `openldap_config_organization` | `embtom` | Organization attribute on the root directory entry. |
| `openldap_config_admin_password` | required | Password for `cn=admin,<base DN>`; generated in the local Vault. |
| `openldap_config_tls_enabled` | `true` | Enables LDAPS listener and TLS configuration. |
| `openldap_config_samba.enabled` | `true` | Includes the Samba schema and Samba-specific indexes. |
| `openldap_config_samba.domain.enabled` | `false` | Creates a `sambaDomain` entry in a new database. Requires a domain name and the Samba server's domain SID. |
| `openldap_config_samba.domain.name` | required when enabled | Samba domain name, for example `EMBTOM`. |
| `openldap_config_samba.domain.sid` | required when enabled | Domain SID reported by `net getdomainsid`. |
| `openldap_config_samba.domain.next_rid` | `1000` | First RID allocated by the Samba domain. |
| `openldap_config_gitlab.enabled` | `false` | Adds GitLab bootstrap entries on a new database; requires `memberof_enabled` and a bind password. |
| `openldap_config_gitlab.memberof_enabled` | `false` | Enables the `memberof` overlay, which derives each entry's `memberOf` attribute from group membership. |
| `openldap_config_gitlab.bind_cn` | `gitlab-bind` | CN of the GitLab read-only LDAP bind account. |
| `openldap_config_gitlab.bind_password` | required | Password for the GitLab bind account; generated in the local Vault. |
| `openldap_config_gitlab.access_group` | `gitlab-users` | `groupOfNames` group used to allow GitLab sign-in. |
| `openldap_config_schemas` | `[]` | Extra schemas, each with `filename` and inline `content`. |
| `openldap_config_samba_schema` | `samba.schema` | Schema file list used when Samba support is enabled. |
| `openldap_config_schema_dir` | `<base dir>/schema` | Destination directory for configured custom schema files. |
| `openldap_config_organizational_units` | `People`, `Groups`, `Services`, `Computers`, `Samba` | Organizational units created in a new database. |
| `openldap_config_indexes` | standard LDAP indexes | Database indexes for general LDAP queries. |
| `openldap_config_samba_indexes` | standard Samba indexes | Extra indexes added when Samba support is enabled. |
| `openldap_config_dir` | `<base dir>/config` | Persistent host directory for generated configuration and bootstrap LDIF files. |
| `openldap_config_file` | `<config dir>/slapd.conf` | Generated OpenLDAP configuration file. |
| `openldap_config_bootstrap_file` | `<config dir>/bootstrap.ldif` | Base directory data imported only for an empty database. |
| `openldap_config_gitlab.bootstrap_file` | `<config dir>/gitlab.ldif` | Optional GitLab entries imported only for an empty database. |

### OpenLDAP Service

| Variable | Default | Purpose |
| --- | --- | --- |
| `openldap_service_user` | `openldap_config_user` | Linux user that runs the rootless Podman service. |
| `openldap_service_name` | `openldap_config_service_name` | Quadlet and container name. |
| `openldap_service_container_method` | `image-pull` | Image source: `image-pull` downloads from a registry; `direct-build` builds and transfers locally. |
| `openldap_service_direct_build_image` | `localhost/openldap:trixie` | Image tag used by `direct-build`. |
| `openldap_service_image_pull_image` | `ghcr.io/embtom/openldap-infra/openldap:<tag>` | Registry image used by `image-pull`; `<tag>` defaults to `latest` or the exact Git release tag. |
| `openldap_service_image` | selected by method | Effective image name; normally do not override it. |
| `openldap_service_containerfile` | `container/openldap/Containerfile` | Containerfile used for local builds. |
| `openldap_service_build_context` | `.` | Build context used for local builds. |
| `openldap_service_build_extra_args` | empty | Additional arguments appended to `podman build`. |
| `openldap_service_force_rebuild` | `false` | Removes the local image before a direct build. |
| `openldap_service_data_dir` | `<base dir>/data` | Persistent LDAP database directory. |
| `openldap_service_data_recreate` | `false` | Stops OpenLDAP and deletes only the database directory before deployment. The next start imports fresh bootstrap data. Destructive; return it to `false` after one deploy. |
| `openldap_service_full_recreate` | `false` | Stops OpenLDAP and deletes the data, generated configuration, and schema directories before deployment. TLS material and the service user remain. Destructive; return it to `false` after one deploy. |
| `openldap_service_unprivileged_port_start` | `389` | Lowest port the rootless service user may bind; managed with sysctl. |
| `openldap_service_ldap_port` | `389` | Published unencrypted LDAP port. |
| `openldap_service_ldaps_port` | `636` | Published LDAPS port when TLS is enabled. |
| `openldap_service_tls_enabled` | `openldap_config_tls_enabled` | Enables TLS mounts and LDAPS publication. |
| `openldap_service_tls_dir` | `<base dir>/tls` | Host directory containing the LDAP certificate and private key. |
| `openldap_service_tls_server_name` | `openldap_external_host` | DNS name placed in the LDAP server certificate. |
| `openldap_service_tls_certificate_name` | `<server name>-<service name>` | PKI artifact prefix for LDAP TLS files. |

### LDAP Account Manager

| Variable | Default | Purpose |
| --- | --- | --- |
| `ldap_account_manager_enabled` | `true` | Deploys LAM when true. |
| `ldap_account_manager_user` | `openldap_service_user` | Linux user that runs the rootless LAM service. |
| `ldap_account_manager_service_name` | `lam` | Quadlet and container name. |
| `ldap_account_manager_container_method` | `image-pull` | Image source: `image-pull` or `direct-build`. |
| `ldap_account_manager_direct_build_image` | `localhost/ldap-account-manager:trixie` | Image tag used by `direct-build`. |
| `ldap_account_manager_image_pull_image` | `ghcr.io/embtom/openldap-infra/ldap-account-manager:<tag>` | Registry image used by `image-pull`; `<tag>` defaults to `latest` or the exact Git release tag. |
| `ldap_account_manager_image` | selected by method | Effective image name; normally do not override it. |
| `ldap_account_manager_containerfile` | `container/ldap-account-manager/Containerfile` | Containerfile used for local builds. |
| `ldap_account_manager_build_context` | `.` | Build context used for local builds. |
| `ldap_account_manager_build_extra_args` | empty | Additional arguments appended to `podman build`. |
| `ldap_account_manager_force_rebuild` | `false` | Removes the local image before a direct build. |
| `ldap_account_manager_config_dir` | `/var/lib/ldap-account-manager/config` | Persistent LAM configuration directory. |
| `ldap_account_manager_data_dir` | `/var/lib/ldap-account-manager/data` | Persistent LAM sessions, temporary files, and logs. |
| `ldap_account_manager_https_port` | `8443` | Published HTTPS port. |
| `ldap_account_manager_tls_enabled` | `openldap_config_tls_enabled` | Enables the HTTPS certificate mount and published HTTPS port. |
| `ldap_account_manager_tls_dir` | `/var/lib/ldap-account-manager/tls` | Host directory containing the LAM web certificate and private key. |
| `ldap_account_manager_tls_server_name` | `openldap_external_host` | DNS name placed in the LAM HTTPS certificate. |
| `ldap_account_manager_tls_certificate_name` | `<hostname>-lam` | PKI artifact prefix for LAM TLS files. |
| `ldap_account_manager_profile_name` | `openldap` | LAM server-profile name created at startup. |
| `ldap_account_manager_server_url` | `ldaps://openldap:636` | LDAP endpoint used inside the private Podman network. |
| `ldap_account_manager_base_dn` | `openldap_config_base_dn` | Directory suffix configured in the LAM server profile. |
| `ldap_account_manager_ca_certificate` | `pki_root_ca_certificate` | Root CA file LAM trusts for LDAPS. |
| `ldap_account_manager_log_destination` | `/var/lib/ldap-account-manager/data/lam.log` | LAM application log file, forwarded to the container journal. |

### PKI Role

| Variable | Default | Purpose |
| --- | --- | --- |
| `pki_root_ca_common_name` | `embtom Infrastructure Root CA` | Subject CN of the root certificate authority. |
| `pki_country` | `DE` | X.509 subject country for generated certificates. |
| `pki_state` | `Bayern` | X.509 subject state for generated certificates. |
| `pki_organization` | `embtom` | X.509 subject organization for generated certificates. |
| `pki_controller_root_dir` | `~/.local/share/embtom/pki` | Controller-side PKI state directory. Protect and back it up. |
| `pki_root_ca_key` | `<root dir>/private/root-ca.key` | Root CA private key path. |
| `pki_root_ca_csr` | `<root dir>/csr/root-ca.csr` | Root CA certificate-signing request path. |
| `pki_root_ca_certificate` | `<root dir>/certs/root-ca.crt` | Root CA certificate path. |
| `pki_intermediate_ca_common_name` | `embtom Infrastructure Issuing CA` | Subject CN of the issuing CA. |
| `pki_intermediate_ca_dir` | `<root dir>/intermediate` | Controller-side issuing CA state directory. |
| `pki_intermediate_ca_key` | `<intermediate dir>/private/intermediate-ca.key` | Issuing CA private key path. |
| `pki_intermediate_ca_csr` | `<intermediate dir>/csr/intermediate-ca.csr` | Issuing CA certificate-signing request path. |
| `pki_intermediate_ca_certificate` | `<intermediate dir>/certs/intermediate-ca.crt` | Issuing CA certificate path. |
| `pki_server_certificates` | defined by playbook | Certificate request list. Each item requires `name`, `common_name`, and `subject_alt_names`. |

### SSSD Client

| Variable | Default | Purpose |
| --- | --- | --- |
| `sssd_client_ldap_host` | required | LDAP server DNS hostname; must match the LDAPS certificate. Set by `scripts/configure-sssd-client.py`. |
| `sssd_client_ldap_uri` | `ldaps://{{ sssd_client_ldap_host }}` | LDAP connection URI used by SSSD. Override directly for advanced setups. |
| `sssd_client_search_base` | `openldap_config_base_dn` | LDAP search base for user and group lookups. |
| `sssd_client_bind_dn` | services bind account | Bind DN used by SSSD to query LDAP. |
| `sssd_client_bind_password` | `{{ openldap_config_services_bind_password }}` | Bind password used by SSSD to query LDAP; keep it in the encrypted Vault. |
| `sssd_client_enumerate` | `true` | Enumerates LDAP users and groups so graphical login managers can list LDAP users. |
| `sssd_client_ca_certificate_source` | `<home>/.local/share/embtom/pki/certs/root-ca.crt` | Controller-side LDAP root CA source file. |
| `sssd_client_ca_certificate` | `/usr/local/share/ca-certificates/openldap-root-ca.crt` | Path where the OpenLDAP root CA certificate is installed on the client. |
| `sssd_client_mkhomedir_enabled` | `true` | Creates a home directory for LDAP users on first login. |
| `sssd_client_packages` | `sssd`, `sssd-ldap`, and related packages | Packages installed to support LDAP authentication. |

## LDAP Account Manager Networking

OpenLDAP and LDAP Account Manager run on the private rootless Podman bridge
network `ldap-services`. LDAP Account Manager can reach the directory through
the DNS name `openldap` over LDAPS on port `636`; its web interface remains
available through the configured HTTPS host port (default: `8443`).

## Security Notes

Secrets should never be committed to the repository. The configuration workflow
stores passwords in the encrypted, Git-ignored Ansible Vault at
`ansible/inventories/group_vars/all/vault.yml`.

Protect the controller-side PKI directory, `~/.local/share/embtom/pki`, because
it contains the CA private keys required to issue trusted certificates. For
production deployments, pin container image versions and back up both LDAP data
and PKI state.

### Container vulnerability monitoring

The container security workflow scans both published `latest` images daily.
For each image, it creates individual issues for HIGH or CRITICAL
vulnerabilities with fixes and groups packages without fixes in one issue.
The grouped issue includes links to matching GitHub security advisories when
available.
It closes issues when a successful scan no longer reports the findings and
reopens them if they return. Separate daily builds use current Debian packages
and fail their scans if fixable HIGH or CRITICAL vulnerabilities remain. Check
Actions for workflow failures: a failed scan cannot synchronize issues.

The monitor only checks the published `latest` image, not release tags, direct
builds, or running hosts. To publish refreshed images, run the CI workflow on
`main`; its existing vulnerability gate must pass. Then redeploy or restart the
service to pull the new image. For pinned deployments, create a new release and
deploy its tag; direct-build deployments must rebuild and redeploy separately.
Configure GitHub issue notifications to receive the alerts. Renovate tracks
declared dependencies but does not update the Debian packages installed during
the image build. Renovate tracks stable LDAP Account Manager releases and
updates the pinned Debian package version and SHA-256 together.

## Development

Run Ansible linting before deployment:

```sh
scripts/ansible-lint
```

Run the container security monitor tests with pytest installed:

```sh
scripts/test-container-security
```

Container images can be built directly from the repository using the
`direct-build` container method. The integration scripts can then be used
against the resulting deployment:

```sh
./scripts/test-openldap
./scripts/test-openldap-admin
./scripts/test-openldap-schema
./scripts/test-openldap-enabled-schemas
./scripts/test-gitlab-ldap
```

The goal of the project is to keep the complete infrastructure reproducible: a
fresh host should be able to receive the same configuration, container images,
TLS trust chain, and LDAP schema from the same Ansible-controlled source.
