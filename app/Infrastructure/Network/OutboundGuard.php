<?php

declare(strict_types=1);

namespace App\Infrastructure\Network;


/**
 * Odchozí spojení na adresy zadané uživatelem (CIMD metadata klienta, SMTP server firmy): host se přeloží
 * a odmítne, pokud některá jeho adresa leží v privátní nebo vyhrazené síti (loopback, RFC 1918, link-local
 * včetně cloud metadat, CGNAT, IPv6 ULA …) a zároveň není v povolených sítích z konfigurace
 * (parametr outbound.allowedNetworks – vývoj, E2E, interní SMTP relay; v Dockeru OUTBOUND_ALLOWED_NETWORKS).
 * Vrací ověřenou IP, na kterou se má spojení navázat – druhý překlad DNS (rebinding) se tak nepoužije.
 */
final class OutboundGuard
{
	private const array BlockedNetworks = [
		'0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12',
		'192.0.0.0/24', '192.0.2.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24',
		'224.0.0.0/4', '240.0.0.0/4',
		'::/96', '::1/128', '::ffff:0:0/96', '64:ff9b::/96', '64:ff9b:1::/48', '100::/64', '2001::/23', '2001:db8::/32',
		'2002::/16', 'fc00::/7', 'fe80::/10', 'ff00::/8',
	];

	/** @var list<string> */
	private readonly array $allowedNetworks;


	/**
	 * @param list<string>|string|false $allowedNetworks sítě v CIDR (nebo samostatné IP); řetězec = výčet oddělený
	 *        čárkami nebo mezerami (proměnná prostředí), false = proměnná nenastavená
	 */
	public function __construct(array|string|false $allowedNetworks = [])
	{
		$list = is_array($allowedNetworks) ? $allowedNetworks : preg_split('~[\s,]+~', (string) $allowedNetworks, -1, PREG_SPLIT_NO_EMPTY);
		$networks = [];
		foreach ($list ?: [] as $network) {
			$network = trim((string) $network);
			if (self::parseNetwork($network) === null) {
				throw new \InvalidArgumentException("Neplatná síť v outbound.allowedNetworks: '$network'.");
			}
			$networks[] = $network;
		}
		$this->allowedNetworks = $networks;
	}


	/**
	 * Přeloží host (doménu nebo IP, IPv6 i v hranatých závorkách) a vrátí povolenou IP pro spojení.
	 * @throws OutboundBlocked
	 */
	public function resolve(string $host): string
	{
		$addresses = self::addressesOf($host);
		if ($addresses === []) {
			throw new OutboundBlocked("Host $host nejde přeložit na IP adresu.");
		}
		foreach ($addresses as $ip) {
			if (!$this->isAllowed($ip)) {
				throw new OutboundBlocked("Host $host vede do privátní nebo vyhrazené sítě ($ip), spojení není povolené.");
			}
		}
		return $addresses[0];
	}


	public function isAllowed(string $ip): bool
	{
		foreach ($this->allowedNetworks as $network) {
			if (self::inNetwork($ip, $network)) {
				return true;
			}
		}
		foreach (self::BlockedNetworks as $network) {
			if (self::inNetwork($ip, $network)) {
				return false;
			}
		}
		return true;
	}


	/** @return list<string> IPv4 adresy před IPv6 */
	private static function addressesOf(string $host): array
	{
		$host = strtolower(trim($host, '[] '));
		if ($host === '') {
			return [];
		}
		if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
			return [$host];
		}
		// systémový resolver (včetně /etc/hosts a DNS Dockeru) pro IPv4, záznamy AAAA zvlášť
		$v4 = gethostbynamel($host) ?: [];
		$v6 = [];
		foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
			if (is_string($record['ipv6'] ?? null)) {
				$v6[] = $record['ipv6'];
			}
		}
		return array_values(array_unique([...$v4, ...$v6]));
	}


	private static function inNetwork(string $ip, string $network): bool
	{
		$address = @inet_pton($ip);
		$parsed = self::parseNetwork($network);
		if ($address === false || $parsed === null || strlen($address) !== strlen($parsed[0])) {
			return false;
		}
		[$base, $bits] = $parsed;
		$bytes = intdiv($bits, 8);
		if (substr($address, 0, $bytes) !== substr($base, 0, $bytes)) {
			return false;
		}
		$rest = $bits % 8;
		if ($rest === 0) {
			return true;
		}
		$mask = (0xFF << (8 - $rest)) & 0xFF;
		return (ord($address[$bytes]) & $mask) === (ord($base[$bytes]) & $mask);
	}


	/** @return array{string, int}|null binární adresa sítě a délka prefixu */
	private static function parseNetwork(string $network): ?array
	{
		$parts = explode('/', $network, 2);
		$bits = $parts[1] ?? null;
		$base = @inet_pton($parts[0]);
		if ($base === false) {
			return null;
		}
		$max = strlen($base) * 8;
		if ($bits === null) {
			return [$base, $max];
		}
		if (!ctype_digit($bits) || (int) $bits > $max) {
			return null;
		}
		return [$base, (int) $bits];
	}
}
