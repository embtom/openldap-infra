<?php

class groupOfNames extends baseModule {

    private const EMPTY_GROUP_MEMBER = 'cn=lam-empty-group-placeholder';

    public function can_manage(): bool {
        return $this->get_scope() === 'group';
    }

    public function get_metaData(): array {
        return [
            'alias' => _('Access group'),
            'attributes' => ['cn', 'description', 'member'],
            'dependencies' => ['depends' => [], 'conflicts' => []],
            'icon' => 'group.svg',
            'is_base' => true,
            'ldap_filter' => ['or' => '(objectClass=groupOfNames)'],
            'objectClasses' => ['groupOfNames'],
            'RDN' => ['cn' => 'normal'],
        ];
    }

    public function display_html_attributes(): htmlElement|array {
        $return = new htmlResponsiveRow();
        $this->addSimpleInputTextField($return, 'cn', _('Group name'), true);
        $this->addSimpleInputTextField($return, 'description', _('Description'));
        $return->add(new htmlResponsiveInputTextarea(
            'groupOfNames_members',
            implode("\n", $this->realMembers($this->attributes['member'] ?? [])),
            70,
            8,
            _('Members'),
            'members'
        ), 12);
        $return->add(new htmlAccountPageButton(static::class, 'members', 'open', _('Select members')));
        return $return;
    }

    public function display_html_members(): htmlElement|array {
        $row = new htmlResponsiveRow();
        $selected = $this->realMembers($this->attributes['member'] ?? []);
        $available = [];
        $types = (new LAM\TYPES\TypeManager())->getConfiguredTypesForScopes(['user', 'serviceAccount']);
        $server = $_SESSION['ldap']->server();
        foreach ($types as $type) {
            $filter = $type->getScope() === 'user'
                ? '(objectClass=person)'
                : '(&(objectClass=organizationalRole)(objectClass=simpleSecurityObject))';
            $additionalFilter = $type->getAdditionalLdapFilter();
            if ($additionalFilter !== '') {
                if (!str_starts_with($additionalFilter, '(')) {
                    $additionalFilter = '(' . $additionalFilter . ')';
                }
                $filter = '(&' . $additionalFilter . $filter . ')';
            }
            $entries = searchLDAPPaged($server, $type->getSuffix(), $filter, ['cn'], 0, $_SESSION['config']->get_searchLimit());
            $error = ldap_errno($server);
            if ($error !== 0) {
                $row->add(new htmlStatusMessage(
                    $error === 4 ? 'WARN' : 'ERROR',
                    sprintf(_('Unable to list all entries under %s.'), htmlspecialchars($type->getSuffix())),
                    getDefaultLDAPErrorString($server)
                ));
            }
            foreach ($entries as $entry) {
                $dn = $entry['dn'];
                if (!in_array_ignore_case($dn, $selected) && !in_array_ignore_case($dn, $available)) {
                    $available[] = $dn;
                }
            }
        }
        natcasesort($selected);
        natcasesort($available);
        $selectedOptions = array_combine($selected, $selected);
        $availableOptions = array_combine($available, $available);
        $this->addDoubleSelectionArea($row, _('Selected members'), _('Available users and service accounts'),
            $selectedOptions, [], $availableOptions, [], 'groupOfNames_picker', false, true);
        $row->add(new htmlAccountPageButton(static::class, 'attributes', 'back', _('Back')));
        return $row;
    }

    public function process_members(): array {
        $members = $this->realMembers($this->attributes['member'] ?? []);
        if (isset($_POST['groupOfNames_picker_left'])) {
            $added = $_POST['groupOfNames_picker_2'] ?? [];
            if (!is_array($added) || count(array_filter($added, 'is_string')) !== count($added)) {
                return [['ERROR', _('Invalid member selection.')]];
            }
            foreach ($added as $dn) {
                if ($dn !== '' && !in_array_ignore_case($dn, $members)) {
                    $members[] = $dn;
                }
            }
        }
        elseif (isset($_POST['groupOfNames_picker_right'])) {
            $removed = $_POST['groupOfNames_picker_1'] ?? [];
            if (!is_array($removed) || count(array_filter($removed, 'is_string')) !== count($removed)) {
                return [['ERROR', _('Invalid member selection.')]];
            }
            $members = array_values(array_filter($members, fn($dn) => !in_array_ignore_case($dn, $removed)));
        }
        $members = $this->realMembers($members);
        $this->attributes['member'] = $members === [] ? [self::EMPTY_GROUP_MEMBER] : $members;
        return [];
    }

    public function process_attributes(): array {
        $errors = [];
        $this->attributes['cn'] = [trim($_POST['cn'] ?? '')];
        $this->attributes['description'] = [trim($_POST['description'] ?? '')];
        if ($this->attributes['description'][0] === '') {
            unset($this->attributes['description']);
        }

        $members = preg_split('/\R/', $_POST['groupOfNames_members'] ?? '');
        $members = array_values(array_unique(array_filter(array_map('trim', $members))));
        $members = $this->realMembers($members);
        $this->attributes['member'] = $members === [] ? [self::EMPTY_GROUP_MEMBER] : $members;
        return $errors;
    }

    private function realMembers(array $members): array {
        return array_values(array_filter(
            $members,
            fn($member) => strcasecmp($member, self::EMPTY_GROUP_MEMBER) !== 0
        ));
    }

    public function module_complete(): bool {
        return isset($this->attributes['cn'][0])
            && $this->attributes['cn'][0] !== ''
            && !empty($this->attributes['member']);
    }

    public function save_attributes(): array {
        return $this->getAccountContainer()->save_module_attributes(
            $this->attributes,
            $this->orig
        );
    }
}
