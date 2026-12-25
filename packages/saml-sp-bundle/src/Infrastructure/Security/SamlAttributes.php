<?php

declare(strict_types=1);

namespace Phil\SamlSpBundle\Infrastructure\Security;

/**
 * The attributes of the security token of a person signed in through an identity provider: what single logout needs
 * once the request is gone, and where the person goes once signed in.
 */
final class SamlAttributes
{
    public const string IDENTITY_PROVIDER = 'phil_saml_sp.identity_provider';

    public const string NAME_ID = 'phil_saml_sp.name_id';

    public const string NAME_ID_FORMAT = 'phil_saml_sp.name_id_format';

    public const string SESSION_INDEX = 'phil_saml_sp.session_index';

    /** The timestamp past which the session is over at the identity provider, clock skew included; null when it sets none. */
    public const string SESSION_END = 'phil_saml_sp.session_end';

    /** The verified identity, on the passport only: it never reaches the session. */
    public const string IDENTITY = 'phil_saml_sp.identity';

    public const string TARGET = 'phil_saml_sp.target';

    public const array ALL = [self::IDENTITY_PROVIDER, self::NAME_ID, self::NAME_ID_FORMAT, self::SESSION_INDEX, self::SESSION_END, self::TARGET];

    private function __construct()
    {
    }
}
