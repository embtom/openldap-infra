<?php

class serviceAccount extends baseType {

    public function __construct($type) {
        parent::__construct($type);
        $this->LABEL_CREATE_ANOTHER_ACCOUNT = _('Create another service account');
        $this->LABEL_BACK_TO_ACCOUNT_LIST = _('Back to service accounts');
    }

    public function getAlias(): string {
        return _('Service accounts');
    }

    public function getDescription(): string {
        return _('LDAP service bind accounts');
    }

    public function getIcon(): string {
        return 'user.svg';
    }

    public function getDefaultListAttributes(): string {
        return '#cn;#description';
    }

    public function supportsFileUpload(): bool {
        return false;
    }
}
