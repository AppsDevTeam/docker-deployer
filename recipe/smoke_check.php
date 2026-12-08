<?php

// Verdict of the smoke check of preprod (app:smoke_check in default.php). Separate from
// default.php, so that it can be tested without Deployer (tests/smoke_check.php).

namespace Deployer;

/**
 * null = the release passes, otherwise why it fails: 'curl' (no HTTP answer at all - connection
 * refused, timeout, empty reply ...), 'denied' (adt/configurator refused preprod - its 403 carries
 * X-App-Preprod-Denied) or 'status' (an answer other than 2xx, 3xx, 401, 403).
 *
 * 401/403 pass: a project whose homepage needs a login or is behind an IP allowlist still proves
 * that the release boots. A 404 does not - the front controller answers it for a page it does not
 * know, but also nginx when release/www is missing; a project whose `/` is a 404 points
 * smoke_check_path at a public page.
 */
function smokeCheckFailure(string $httpCode, string $curlExit, string $preprodDenied = ''): ?string
{
	if ($curlExit !== '0') {
		return 'curl';
	}
	if ($preprodDenied !== '') {
		return 'denied';
	}
	if (!ctype_digit($httpCode)) {
		return 'status';
	}
	$code = (int) $httpCode;
	return ($code >= 200 && $code < 400) || $code === 401 || $code === 403 ? null : 'status';
}

/**
 * Host header of the smoke check. PROJECT_URL may list several domains separated by commas
 * (adt/make: the TLS certificate gets them all, CN = the first) - sent whole as Host, a
 * multi-tenant front controller picking the tenant by domain answers 404 for the unknown host.
 */
function smokeCheckHost(string $projectUrl): string
{
	return trim(explode(',', $projectUrl)[0]);
}

/**
 * curl of the smoke check through the edge proxy of the host (nginx-proxy publishes 443 and the preprod
 * port 4434 for every vhost): --resolve keeps TLS and SNI of the domain, the request comes to the proxy
 * from the host, which its X-App-Preprod-Allowed lets in. Prints "<http code>|<X-App-Preprod-Denied>|<curl
 * exit>" (`; echo` - run() throws on a non-zero exit and the exit code is what tells the cases apart).
 * -k: the certificate of a vhost in the bank zones is not from a public CA, and the target is loopback.
 */
function smokeCheckCurl(string $host, string $path, int $port = 4434, int $maxTime = 60): string
{
	return 'curl -k -s -o /dev/null --connect-timeout 10 --max-time ' . $maxTime
		. ' -w "%{http_code}|%header{x-app-preprod-denied}"'
		. ' --resolve ' . escapeshellarg("$host:$port:127.0.0.1")
		. ' ' . escapeshellarg("https://$host:$port$path") . '; echo "|$?"';
}

/** @return array{string, string, string} http code, X-App-Preprod-Denied, curl exit */
function smokeCheckParse(string $output): array
{
	return array_pad(array_map('trim', explode('|', trim($output))), 3, '');
}
