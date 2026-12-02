<?php

declare(strict_types=1);

/**
 * This file is part of the MultiFlexi package
 *
 * https://multiflexi.eu/
 *
 * (c) Vítězslav Dvořák <http://vitexsoftware.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace MultiFlexi\CredentialProtoType;

/**
 * Description of Mail.
 *
 * author Vitex <info@vitexsoftware.cz>
 *
 * @no-named-arguments
 */
class Mail extends \MultiFlexi\CredentialProtoType implements \MultiFlexi\credentialTypeInterface, \MultiFlexi\checkableCredentialInterface
{
    public static string $logo = 'Mail.svg';

    public function __construct()
    {
        parent::__construct();

        $dsnField = new \MultiFlexi\ConfigField('MAIL_DSN', 'string', _('Mailer DSN'), _('Symfony Mailer DSN string (e.g. smtp://user:pass@smtp.example.com:465)'));
        $dsnField->setHint('smtp://user:pass@smtp.example.com:465')->setValue('');

        $fromField = new \MultiFlexi\ConfigField('MAIL_FROM', 'string', _('Sender Address'), _('Default sender email address'));
        $fromField->setHint('noreply@example.com')->setValue('');

        $this->configFieldsInternal->addField($dsnField);
        $this->configFieldsInternal->addField($fromField);
    }

    public function load(int $credTypeId)
    {
        $loaded = parent::load($credTypeId);

        foreach ($this->configFieldsInternal->getFields() as $field) {
            $this->configFieldsProvided->addField($field);
        }

        return $loaded;
    }

    #[\Override]
    public function prepareConfigForm(): void
    {
    }

    public function name(): string
    {
        return _('Mail (SMTP)');
    }

    public function description(): string
    {
        return _('SMTP mail delivery via Symfony Mailer');
    }

    public function uuid(): string
    {
        return 'f6c8e33b-9d10-4766-9eff-6e21c468cd6f';
    }

    #[\Override]
    public function logo(): string
    {
        return self::$logo;
    }

    /**
     * Offline availability check: validates the DSN and resolves the host.
     *
     * It deliberately opens NO network connection to the mail server. This
     * check runs before every job and on every page render; it used to open a
     * bare TCP connection to the SMTP port and close it at once. Pointed at a Microsoft 365
     * MX (*.mail.protection.outlook.com, default port 25) that produced
     * thousands of empty TCP sessions per day, which Microsoft treats as
     * address harvesting and answered by blocking our whole IP range for
     * Outlook.com delivery (Redmine spoje#20887). An empty connect also proves
     * little: a real send is the only reliable test, and the job itself does
     * that. Use the "Test SMTP connection" button in the credential form for
     * an interactive, protocol-correct check (banner, EHLO, QUIT).
     */
    #[\Override]
    public function checkAvailability(): \MultiFlexi\CredentialCheckResult
    {
        $dsn = (string) ($this->configFieldsInternal->getFieldByCode('MAIL_DSN')?->getValue() ?? '');

        if ($dsn === '') {
            return new \MultiFlexi\CredentialCheckResult(
                \MultiFlexi\CredentialState::Misconfigured,
                _('MAIL_DSN is not set'),
                time(),
            );
        }

        $parsed = parse_url($dsn);

        if ($parsed === false || empty($parsed['host'])) {
            return new \MultiFlexi\CredentialCheckResult(
                \MultiFlexi\CredentialState::Misconfigured,
                _('MAIL_DSN cannot be parsed — check the DSN format (e.g. smtp://user:pass@host:465)'),
                time(),
            );
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? 'smtp'));
        $host = trim((string) $parsed['host'], '[]');

        // Local transports and Symfony's "default" placeholder host have nothing to resolve.
        if (\in_array($scheme, ['sendmail', 'native', 'null'], true) || $host === 'default') {
            return new \MultiFlexi\CredentialCheckResult(
                \MultiFlexi\CredentialState::Available,
                sprintf(_('Local mail transport %s configured (connection not tested)'), $scheme),
                time(),
                3600,
            );
        }

        if (!self::hostResolves($host)) {
            return new \MultiFlexi\CredentialCheckResult(
                \MultiFlexi\CredentialState::Unavailable,
                sprintf(_('Mail server host %s does not resolve in DNS'), $host),
                time(),
                60,
            );
        }

        return new \MultiFlexi\CredentialCheckResult(
            \MultiFlexi\CredentialState::Available,
            sprintf(_('DSN valid, host %s resolves (connection not tested)'), $host),
            time(),
            3600,
        );
    }

    /**
     * DNS-only reachability: an IP literal, an A/AAAA record or an MX record.
     */
    public static function hostResolves(string $host): bool
    {
        if (filter_var($host, \FILTER_VALIDATE_IP) !== false) {
            return true;
        }

        if (gethostbynamel($host) !== false) {
            return true;
        }

        $records = @dns_get_record($host, \DNS_AAAA | \DNS_MX);

        return \is_array($records) && $records !== [];
    }
}
