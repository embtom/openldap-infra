#!/bin/sh
set -eu

check_packages() {
  if dpkg-query -W -f='${db:Status-Status}' systemd 2>/dev/null | grep -qx installed; then
    echo "The systemd package must not be installed in the LAM container" >&2
    return 1
  fi

  local nginx_version
  nginx_version="$(dpkg-query -W -f='${Version}' nginx)"
  if ! dpkg --compare-versions "$nginx_version" ge 1.26.3-3+deb13u11; then
    echo "nginx is older than the Debian security update 1.26.3-3+deb13u11" >&2
    return 1
  fi

  local curl_version
  curl_version="$(dpkg-query -W -f='${Version}' libcurl4t64)"
  if ! dpkg --compare-versions "$curl_version" ge '8.21.0~'; then
    echo "libcurl must be at least version 8.21.0" >&2
    return 1
  fi
  if ! php -r 'exit(version_compare(curl_version()["version"], "8.21.0", ">=") ? 0 : 1);'; then
    echo "PHP cURL must use libcurl 8.21.0 or newer" >&2
    return 1
  fi
}

create_tls_certificate() {
  mkdir -p /tls
  openssl req -x509 -newkey rsa:2048 -nodes -keyout /tls/private.key \
    -out /tls/fullchain.crt -days 1 -subj /CN=localhost >/dev/null 2>&1
}

start_lam() {
  /usr/local/bin/ldap-account-manager-entrypoint &
  pid=$!
  trap 'kill "$pid" 2>/dev/null || true' EXIT
}

login_page_is_available() {
  php -r '
    $context = stream_context_create(["ssl" => [
      "verify_peer" => false, "verify_peer_name" => false
    ]]);
    $body = file_get_contents("https://127.0.0.1/templates/login.php", false, $context);
    exit($body !== false && stripos($body, "LDAP Account Manager") !== false ? 0 : 1);
  ' 2>/dev/null
}

check_lam_configuration() {
  test -f /var/lib/ldap-account-manager/config/config.cfg
  test ! -L /var/lib/ldap-account-manager/config/config.cfg
  test "$(readlink -f /usr/share/ldap-account-manager/config/config.cfg)" = \
    /var/lib/ldap-account-manager/config/config.cfg
  php -r '
    $config = json_decode(file_get_contents("/usr/share/ldap-account-manager/config/config.cfg"), true);
    exit(($config["default"] ?? null) === getenv("LAM_PROFILE_NAME")
      && ($config["logDestination"] ?? null) === getenv("LAM_LOG_DESTINATION") ? 0 : 1);
  '
}

check_lam_group_profile() {
  php -r '
    require_once "/usr/share/ldap-account-manager/lib/config.inc";
    $manager = new ServerProfilePersistenceManager();
    $name = getenv("LAM_PROFILE_NAME");
    $profile = $manager->loadProfile($name);
    $settings = $profile->get_typeSettings();
    $settings["modules_group"] = "posixGroup,sambaGroupMapping,groupOfNames";
    $settings["modules_group_other"] = "posixGroup";
    $profile->set_typeSettings($settings);
    $types = $profile->get_ActiveTypes();
    $types[] = "group_other";
    $profile->set_ActiveTypes($types);
    $manager->saveProfile($profile, $name);
  '
  /usr/local/bin/ldap-account-manager-bootstrap-profile
  /usr/local/bin/ldap-account-manager-bootstrap-profile
  php /test/test_lam_groups.php
}

check_packages
create_tls_certificate
start_lam

for attempt in 1 2 3 4 5 6 7 8 9 10; do
  kill -0 "$pid"
  if login_page_is_available; then
    check_lam_configuration
    check_lam_group_profile
    echo "LAM login page is available over HTTPS"
    exit 0
  fi
  sleep 1
done
echo "LAM login page did not become available" >&2
exit 1
