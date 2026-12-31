<?php

declare(strict_types=1);

/*
 * Answers one HTTPS request with the pass type written in the certificate the client shows, and refuses a client
 * without one. It prints its port first.
 *
 *     php tls-server.php <its certificate and key> <the authority both sides trust>
 */
$arguments = array_values(array_filter((array) ($_SERVER['argv'] ?? []), is_string(...)));
$context = stream_context_create(['ssl' => [
    'local_cert' => $arguments[1] ?? '',
    'cafile' => $arguments[2] ?? '',
    'verify_peer' => true,
    'verify_peer_name' => false,
    'capture_peer_cert' => true,
]]);
$server = stream_socket_server('tls://127.0.0.1:0', context: $context);

if (false === $server) {
    exit(1);
}

echo substr((string) strrchr((string) stream_socket_get_name($server, false), ':'), 1), "\n";
$client = stream_socket_accept($server, 15);

if (false === $client) {
    exit(1);
}

while (!in_array(fgets($client), [false, "\r\n"], true)) {
}

$options = stream_context_get_options($client)['ssl'] ?? null;
$certificate = is_array($options) ? $options['peer_certificate'] ?? null : null;
$subject = $certificate instanceof OpenSSLCertificate ? openssl_x509_parse($certificate)['subject'] ?? [] : [];
$type = is_array($subject) && is_string($subject['UID'] ?? null) ? $subject['UID'] : 'nobody';
fwrite($client, "HTTP/1.1 200 OK\r\nConnection: close\r\nContent-Length: ".strlen($type)."\r\n\r\n".$type);
fclose($client);
