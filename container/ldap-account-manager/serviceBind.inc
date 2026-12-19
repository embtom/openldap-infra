<?php

class serviceBind extends baseModule implements passwordService {

    public function can_manage(): bool {
        return $this->get_scope() === 'serviceAccount';
    }

    public function get_metaData(): array {
        return [
            'alias' => _('Service bind account'),
            'attributes' => ['cn', 'description', 'userPassword'],
            'dependencies' => ['depends' => [], 'conflicts' => []],
            'icon' => 'user.svg',
            'is_base' => true,
            'ldap_filter' => ['or' => '(&(objectClass=organizationalRole)(objectClass=simpleSecurityObject))'],
            'objectClasses' => ['organizationalRole', 'simpleSecurityObject'],
            'RDN' => ['cn' => 'normal'],
        ];
    }

    public function display_html_attributes(): htmlElement|array {
        $row = new htmlResponsiveRow();
        $this->addSimpleInputTextField($row, 'cn', _('Name'), true);
        $this->addSimpleInputTextField($row, 'description', _('Description'));
        return $row;
    }

    public function process_attributes(): array {
        $this->attributes['cn'] = [trim($_POST['cn'] ?? '')];
        $description = trim($_POST['description'] ?? '');
        if ($description === '') {
            unset($this->attributes['description']);
        }
        else {
            $this->attributes['description'] = [$description];
        }
        return [];
    }

    public function module_complete(): bool {
        return isset($this->attributes['cn'][0])
            && $this->attributes['cn'][0] !== ''
            && (!$this->getAccountContainer()->isNewAccount || !empty($this->attributes['userPassword'][0]));
    }

    public function managesPasswordAttributes(): bool {
        return true;
    }

    public function supportsForcePasswordChange(): bool {
        return false;
    }

    public function passwordChangeRequested(string $password, array $modules, bool $forcePasswordChange): array {
        if (!in_array(static::class, $modules, true)) {
            return [];
        }
        if ($password === '') {
            return [['ERROR', _('Password must not be empty.')]];
        }
        $result = checkPasswordStrength($password, $this->attributes['cn'][0] ?? null, []);
        if (!$result->isValid()) {
            return [['ERROR', $result->getTextMessage()]];
        }
        $this->attributes['userPassword'] = [pwd_hash($password, true, 'CRYPT-SHA512')];
        return [];
    }

    public function supportsPasswordQuickChangePage(): bool {
        return false;
    }

    public function addPasswordQuickChangeAccountDetails(htmlResponsiveRow $row): void {
    }

    public function getPasswordQuickChangeOptions(bool $forcePasswordChangeByDefault): array {
        return [];
    }

    public function getPasswordQuickChangeChanges(string $password): array {
        return [];
    }

    public function getPasswordQuickChangePasswordStrengthUserName(): ?string {
        return $this->attributes['cn'][0] ?? null;
    }

    public function getPasswordQuickChangePasswordStrengthAttributes(): array {
        return [];
    }

    public function getPasswordQuickChangeIsPasswordInHistory(string $password): bool {
        return false;
    }
}
