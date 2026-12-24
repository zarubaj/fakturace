<?php

declare(strict_types=1);

namespace App\Model\Company;


/** Velikost loga v hlavičce PDF: rámeček, do kterého se logo vejde (poměr stran zůstává, menší se nezvětšuje). */
enum LogoSize: string
{
	case Small = 'small';
	case Medium = 'medium';
	case Large = 'large';


	/** nejvyšší šířka v mm */
	public function maxWidth(): int
	{
		return match ($this) {
			self::Small => 36,
			self::Medium => 48,
			self::Large => 60,
		};
	}


	/** nejvyšší výška v mm */
	public function maxHeight(): int
	{
		return match ($this) {
			self::Small => 10,
			self::Medium => 15,
			self::Large => 20,
		};
	}
}
