<?php

declare(strict_types=1);

namespace App\Model\NumberSeries;

use Doctrine\ORM\Mapping as ORM;


/**
 * Čítač řady pro jedno období. Zapisuje se jen přes NumberSeriesCounterStore (řádkový zámek FOR UPDATE),
 * entita slouží pro schéma a čtení.
 */
#[ORM\Entity]
#[ORM\Table(name: 'number_series_counter')]
#[ORM\UniqueConstraint(columns: ['number_series_id', 'period_key'])]
class NumberSeriesCounter
{
	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: NumberSeries::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private NumberSeries $numberSeries;

	#[ORM\Column(type: 'string', length: 7)]
	private string $periodKey;

	#[ORM\Column(type: 'integer', options: ['unsigned' => true])]
	private int $lastNumber = 0;

	#[ORM\Column(type: 'datetime_immutable')]
	private \DateTimeImmutable $createdAt;

	#[ORM\Column(type: 'datetime_immutable')]
	private \DateTimeImmutable $updatedAt;


	private function __construct(NumberSeries $series, string $periodKey, \DateTimeImmutable $now)
	{
		$this->numberSeries = $series;
		$this->periodKey = $periodKey;
		$this->createdAt = $this->updatedAt = $now;
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getPeriodKey(): string
	{
		return $this->periodKey;
	}


	public function getLastNumber(): int
	{
		return $this->lastNumber;
	}
}
