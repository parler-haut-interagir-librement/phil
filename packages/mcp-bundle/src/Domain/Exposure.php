<?php

declare(strict_types=1);

namespace Phil\McpBundle\Domain;

/**
 * What a tool exposes the agent to. One session holding all three — private data, text from outside the site, and a
 * way to send data out — is the "lethal trifecta": text an outsider wrote can then make the agent leak the private
 * data. The bundle refuses the call that would complete it.
 */
enum Exposure: string
{
    /** The tool reads what is not public: members' data, drafts, orders. */
    case PrivateData = 'private_data';

    /** The tool returns text the site does not control: comments, messages, pages fetched elsewhere. */
    case OutsideText = 'outside_text';

    /** The tool can send data off the site: an e-mail, a request to an address the agent gives, a public post. */
    case Exfiltration = 'exfiltration';
}
