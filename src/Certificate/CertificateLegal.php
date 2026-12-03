<?php

namespace App\Certificate;

/**
 * The solemn, legal-sounding text of the institution printed on a certificate. The visitor picks one
 * of the variants, or none. The words themselves are in translations/buro.bg.yaml under "legal.<value>".
 */
enum CertificateLegal: string
{
    case Faith = 'vyara';
    case Word = 'dumi';
    case Fact = 'fakt';
    case Eternity = 'vechnost';

    public const DEFAULT = self::Faith;

    /** The value of the "no text" choice in the form. */
    public const NONE = 'bez';

    /** Key of the short name in the "buro" texts. */
    public function nameKey(): string
    {
        return 'legal.'.$this->value.'.name';
    }

    /** Key of the text itself. */
    public function textKey(): string
    {
        return 'legal.'.$this->value.'.text';
    }
}
