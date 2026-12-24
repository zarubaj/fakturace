<?php

declare(strict_types=1);

namespace App\Model\Document;


/** Vydaný doklad (faktura odběrateli), nebo přijatý (faktura / účtenka od dodavatele). */
enum DocumentDirection: string
{
	case Issued = 'issued';
	case Received = 'received';
}
