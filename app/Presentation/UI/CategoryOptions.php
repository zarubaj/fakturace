<?php

declare(strict_types=1);

namespace App\Presentation\UI;

use App\Application\Finance\CategoryDto;


/**
 * Položky selectu kategorií seskupené podle skupiny (optgroup): podkategorie mohou mít stejný název v různých
 * skupinách. Samostatné kategorie (bez skupiny) jsou nahoře bez optgroup. Select používat se setTranslator(null).
 */
final class CategoryOptions
{
	/**
	 * @param list<CategoryDto> $categories ze služby ListCategoriesQuery (strom)
	 * @param list<int|null> $keep id kategorií, které v nabídce zůstanou i neaktivní (už přiřazené)
	 * @return array<int|string, string|array<int, string>>
	 */
	public static function build(array $categories, array $keep = []): array
	{
		$groupNames = [];
		foreach ($categories as $category) {
			if ($category->isGroup) {
				$name = $category->name;
				while (in_array($name, $groupNames, true)) {
					$name .= ' ';
				}
				$groupNames[$category->id] = $name;
			}
		}
		$standalone = [];
		$grouped = [];
		foreach ($categories as $category) {
			if ($category->isGroup || (!$category->assignable && !in_array($category->id, $keep, true))) {
				continue;
			}
			if ($category->parentId !== null && isset($groupNames[$category->parentId])) {
				$grouped[$groupNames[$category->parentId]][$category->id] = $category->name;
			} else {
				$standalone[$category->id] = $category->name;
			}
		}
		return $standalone + $grouped;
	}
}
