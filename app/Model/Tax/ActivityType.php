<?php

declare(strict_types=1);

namespace App\Model\Tax;


/** Činnost OSVČ v měsíci: hlavní, vedlejší (zaměstnání, důchod, rodičovská…), žádná. */
enum ActivityType: string
{
	case Main = 'main';
	case Side = 'side';
	case None = 'none';
}
