<?php

declare(strict_types=1);

/*
 * One racer of ServerDonations: connects to the server, waits until the starting file exists, does one thing to the
 * gifts, and prints what came of it.
 */

use Phil\DonationsBundle\Application\Message\SendTributeNotice;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\DonationsBundle\Infrastructure\Doctrine\DbalDonations;
use Phil\DonationsBundle\Infrastructure\Mailer\DonationMail;
use Phil\DonationsBundle\Infrastructure\Messenger\SendTributeNoticeHandler;
use Phil\DonationsBundle\Tests\Integration\Server;
use Phil\DonationsBundle\Tests\Unit\Fixture\Gifts;
use Phil\DonationsBundle\Tests\Unit\Fixture\RecordingMailer;
use Phil\DonationsBundle\Tests\Unit\Infrastructure\Catalogues;
use Phil\DonationsBundle\Tests\Unit\Infrastructure\CommerceFixture;

// The monorepo's, or that of the package installed alone.
foreach ([dirname(__DIR__, 4).'/vendor/autoload.php', dirname(__DIR__, 2).'/vendor/autoload.php'] as $autoload) {
    if (is_file($autoload)) {
        require $autoload;

        break;
    }
}

$arguments = is_array($_SERVER['argv'] ?? null) ? array_map(static fn (mixed $argument): string => is_string($argument) ? $argument : '', array_values($_SERVER['argv'])) : [];
[, $url, $action, $racer, $barrier] = [...$arguments, '', '', '', '', ''];
$connection = Server::connect($url);
$connection->executeQuery('SELECT 1');
$donations = new DbalDonations($connection);

while (!is_file($barrier)) {
    usleep(500);
    clearstatcache(true, $barrier);
}

// Long enough for the other processes to read the row, if nothing made them wait.
$refund = static function (Donation $donation): void {
    usleep(50_000);
    $donation->refund(Gifts::money(1_000));
};

if ('refund' === $action) {
    $donations->change('A-1#1', $refund);
    echo 'refunded';
} elseif ('both' === $action) {
    $donations->changeAll('0' === (string) ((int) $racer % 2) ? ['A-1#1', 'A-2#1'] : ['A-2#1', 'A-1#1'], static function (array $gifts) use ($refund): void {
        array_map($refund, $gifts);
    });
    echo 'changed';
} else {
    $mailer = new RecordingMailer();
    new SendTributeNoticeHandler($donations, new CommerceFixture()->funds, new DonationMail(Catalogues::translator()), $mailer)(new SendTributeNotice('A-1#1'));
    echo [] === $mailer->sent ? 'silent' : 'sent';
}
