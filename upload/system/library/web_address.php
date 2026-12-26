<?php
namespace Fcommerce\System\Library;
/**
 * Class WebAddress
 *
 * Addresses that somebody typed or that are in a file, and that the shop opens by itself. Only those that everybody on the internet can
 * reach: nobody looks into the network of the server with them.
 *
 * @package Fcommerce\System\Library
 */
class WebAddress {
	/**
	 * Addresses that are not public, besides those that PHP knows
	 */
	private const CLOSED = ['0.0.0.0/8', '100.64.0.0/10', '192.0.0.0/24', '192.88.99.0/24', '198.18.0.0/15', '224.0.0.0/4', '240.0.0.0/4', '::/96', '::ffff:0:0/96', '64:ff9b::/96', '64:ff9b:1::/48', '100::/64', '2001::/23', '2002::/16', 'fc00::/7', 'fe80::/10', 'fec0::/10', 'ff00::/8'];
	/**
	 * @var array<string, array<int, string>> hosts that were looked up
	 */
	private array $ips = [];

	/**
	 * Constructor
	 *
	 * @param array<int, string> $own   hosts in the own network that may be opened, at any port
	 * @param array<int, int>    $ports
	 */
	public function __construct(private array $own = [], private array $ports = [80, 443]) {
		$this->own = array_map('strtolower', $own);
	}

	/**
	 * Check an address. The connection has to go to the IP that was checked (CURLOPT_RESOLVE): a name that answers with another one a
	 * moment later changes nothing.
	 *
	 * @throws \RuntimeException with the code of a text: address, private or answer
	 *
	 * @return array{0: string, 1: string, 2: string} the address, host:port:ip for curl, and scheme://host:port
	 */
	public function check(string $url): array {
		// Letters of other alphabets in a path are sent the way a browser does
		$url = (string)preg_replace_callback('/[^\x21-\x7e]/', static fn (array $match): string => rawurlencode($match[0]), trim($url));
		$part = parse_url($url);
		$scheme = strtolower($part['scheme'] ?? '');
		$host = strtolower(trim($part['host'] ?? '', '[]'));

		if (!$part || !in_array($scheme, ['http', 'https'], true) || $host === '' || isset($part['user']) || isset($part['pass']) || preg_match('/[^a-z0-9.:_-]/', $host)) {
			throw new \RuntimeException('address');
		}

		$own = in_array($host, $this->own, true);
		$port = $part['port'] ?? ($scheme == 'https' ? 443 : 80);

		if (!$own && !in_array($port, $this->ports, true)) {
			throw new \RuntimeException('address');
		}

		$ips = $this->ips[$host] ??= filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6'));

		if (!$ips) {
			throw new \RuntimeException('answer');
		}

		foreach ($own ? [] : $ips as $ip) {
			if (!self::isPublic($ip)) {
				throw new \RuntimeException('private');
			}
		}

		// Written again from its parts, so that nobody reads another host in it
		$origin = $scheme . '://' . (str_contains($host, ':') ? '[' . $host . ']' : $host) . ':' . $port;

		return [$origin . ($part['path'] ?? '/') . (isset($part['query']) ? '?' . $part['query'] : ''), $host . ':' . $port . ':' . (str_contains($ips[0], ':') ? '[' . $ips[0] . ']' : $ips[0]), $origin];
	}

	/**
	 * An address that everybody on the internet can reach
	 */
	public static function isPublic(string $ip): bool {
		return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE) !== false && !fc_ip_in($ip, self::CLOSED);
	}
}
