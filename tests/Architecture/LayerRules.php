<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPat\Selector\Selector;
use PHPat\Test\Builder\Rule;
use PHPat\Test\PHPat;


/** Směr závislostí: Model ← Application ← Infrastructure / adaptéry. */
final class LayerRules
{
	/** doména zná jen brick/money, Doctrine mapování (atributy, kolekce) a PHP */
	public function testModelIsFrameworkFree(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace('App\Model'))
			->canOnlyDependOn()
			->classes(
				Selector::inNamespace('App\Model'),
				Selector::inNamespace('Brick'),
				Selector::inNamespace('Doctrine\ORM\Mapping'),
				Selector::inNamespace('Doctrine\Common\Collections'),
			);
	}


	/** aplikační vrstva nezná infrastrukturu ani adaptéry */
	public function testApplicationDoesNotDependOnOuterLayers(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace('App\Application'))
			->shouldNotDependOn()
			->classes(
				Selector::inNamespace('App\Infrastructure'),
				Selector::inNamespace('App\Presentation'),
				Selector::inNamespace('App\Adapter'),
				Selector::inNamespace('Doctrine\ORM\EntityManager'),
				Selector::inNamespace('Nette\Application'),
				Selector::inNamespace('Mcp'),
				Selector::inNamespace('League'),
			);
	}


	/** adaptéry (UI, REST, MCP) nepracují s entitami ani repository – jen se službami a DTO */
	public function testAdaptersDoNotUseEntities(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace('App\Presentation'), Selector::inNamespace('App\Adapter'))
			->shouldNotDependOn()
			->classes(
				Selector::inNamespace('App\Model\Account'),
				Selector::inNamespace('App\Model\Company'),
				Selector::inNamespace('App\Model\Contact'),
				Selector::inNamespace('App\Model\Document'),
				Selector::inNamespace('App\Model\NumberSeries'),
				Selector::inNamespace('App\Model\Payment'),
				Selector::inNamespace('App\Model\File'),
				Selector::inNamespace('App\Model\Tax'),
				Selector::inNamespace('App\Model\Legislation'),
				Selector::inNamespace('App\Model\Finance'),
				Selector::inNamespace('App\Infrastructure\OAuth\Entity'),
			)
			->excluding(Selector::classname('App\Model\Document\DocumentNotEditable'));
	}
}
