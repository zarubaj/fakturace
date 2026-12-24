<?php

declare(strict_types=1);

namespace App\Infrastructure\ExchangeRate;

use App\Application\Currency\ExchangeRates;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Nette\Caching\Cache;
use Nette\Caching\Storage;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;


/**
 * Kurzy devizového trhu ČNB (denni_kurz.txt?date=DD.MM.YYYY): lístek platný k datu (ČNB vyhlašuje v pracovní dny
 * kolem 14:30, pro víkend a svátek vrací poslední vyhlášený). Lístek se cachuje – minulé dny natrvalo, dnešek
 * a budoucnost hodinu (ještě nemusí být vyhlášený). Timeout 5 s.
 */
final class CnbExchangeRates implements ExchangeRates
{
	public const string DefaultUrl = 'https://www.cnb.cz/cs/financni-trhy/devizovy-trh/kurzy-devizoveho-trhu/kurzy-devizoveho-trhu/denni_kurz.txt';

	private readonly Cache $cache;

	private readonly HttpClientInterface $client;


	public function __construct(
		Storage $storage,
		private readonly Clock $clock,
		private readonly string $url = self::DefaultUrl,
		?HttpClientInterface $client = null,
	) {
		$this->cache = new Cache($storage, 'cnb-rates');
		$this->client = $client ?? HttpClient::create(['timeout' => 5, 'max_duration' => 5]);
	}


	public function rate(string $currency, \DateTimeImmutable $date): BigDecimal
	{
		if ($currency === 'CZK') {
			return BigDecimal::one();
		}
		$key = $date->format('Y-m-d');
		$rates = $this->cache->load($key);
		if (!is_array($rates)) {
			$rates = self::parse($this->fetch($date));
			$this->cache->save($key, $rates, [Cache::Expire => $date < $this->clock->today() ? null : '1 hour']);
		}
		$rate = $rates[$currency] ?? null;
		if (!is_string($rate)) {
			throw new DomainError('exchange_rate.unavailable', ['currency' => $currency, 'date' => $date->format('j. n. Y')]);
		}
		return BigDecimal::of($rate);
	}


	/**
	 * „země|měna|množství|kód|kurz“, kurz s desetinnou čárkou za uvedené množství → kurz za 1 jednotku
	 * @return array<string, string>
	 */
	public static function parse(string $text): array
	{
		$rates = [];
		foreach (preg_split('~\R~', $text) ?: [] as $line) {
			$parts = explode('|', trim($line));
			if (count($parts) !== 5 || !preg_match('~^[A-Z]{3}$~', $parts[3]) || !ctype_digit($parts[2])) {
				continue;
			}
			$rate = BigDecimal::of(str_replace(',', '.', $parts[4]))->dividedBy((int) $parts[2], 6, RoundingMode::HalfUp);
			$rates[$parts[3]] = (string) $rate;
		}
		return $rates;
	}


	private function fetch(\DateTimeImmutable $date): string
	{
		try {
			return $this->client->request('GET', $this->url, ['query' => ['date' => $date->format('d.m.Y')]])->getContent();
		} catch (ExceptionInterface) {
			throw new DomainError('exchange_rate.unavailable', ['currency' => '', 'date' => $date->format('j. n. Y')]);
		}
	}
}
