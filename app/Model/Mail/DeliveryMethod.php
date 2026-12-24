<?php

declare(strict_types=1);

namespace App\Model\Mail;


/** Jak se doklad dostal k odběrateli. */
enum DeliveryMethod: string
{
	case Email = 'email';
	/** uživatel označil „odesláno“ bez fyzického odeslání z aplikace */
	case Manual = 'manual';
	/** doklad převzatý z jiného systému (migrace) nebo zamčený migrací schématu */
	case Import = 'import';
}
