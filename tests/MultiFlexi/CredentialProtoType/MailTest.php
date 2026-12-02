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

namespace Test\MultiFlexi\CredentialProtoType;

use MultiFlexi\CredentialProtoType\Mail;
use PHPUnit\Framework\TestCase;

class MailTest extends TestCase
{
    public function testName(): void
    {
        $this->assertNotEmpty((new Mail())->name());
    }

    public function testDescription(): void
    {
        $this->assertNotEmpty((new Mail())->description());
    }

    public function testUuid(): void
    {
        $uuid = (new Mail())->uuid();
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/',
            $uuid,
        );
    }

    public function testLogo(): void
    {
        $this->assertSame('Mail.svg', (new Mail())->logo());
    }

    /**
     * The check must stay offline: it never opens a connection to the mail
     * server (Redmine spoje#20887), so these cases need no network at all.
     *
     * @dataProvider offlineDsnProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('offlineDsnProvider')]
    public function testCheckAvailabilityIsOffline(string $dsn, \MultiFlexi\CredentialState $expected): void
    {
        $mail = new Mail();
        $mail->fieldsInternal()->getFieldByCode('MAIL_DSN')->setValue($dsn);

        $this->assertSame($expected, $mail->checkAvailability()->state);
    }

    /**
     * @return array<string, array{0: string, 1: \MultiFlexi\CredentialState}>
     */
    public static function offlineDsnProvider(): iterable
    {
        return [
            'empty' => ['', \MultiFlexi\CredentialState::Misconfigured],
            'unparsable' => ['not a dsn', \MultiFlexi\CredentialState::Misconfigured],
            'sendmail' => ['sendmail://default', \MultiFlexi\CredentialState::Available],
            'ip literal' => ['smtp://192.0.2.1:25', \MultiFlexi\CredentialState::Available],
        ];
    }

    public function testCheckAvailabilityDoesNotOpenSockets(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        $this->assertNotFalse($server, $errstr);

        try {
            $address = stream_socket_get_name($server, false);
            $this->assertNotFalse($address);
            $mail = new Mail();
            $mail->fieldsInternal()->getFieldByCode('MAIL_DSN')->setValue('smtp://'.$address);

            for ($attempt = 0; $attempt < 3; ++$attempt) {
                $this->assertSame(\MultiFlexi\CredentialState::Available, $mail->checkAvailability()->state);
            }

            $read = [$server];
            $write = null;
            $except = null;
            $this->assertSame(0, stream_select($read, $write, $except, 0), 'Automatic availability checks must not connect to the SMTP server');
        } finally {
            fclose($server);
        }
    }
}
