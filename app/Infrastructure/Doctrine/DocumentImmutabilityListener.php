<?php

declare(strict_types=1);

namespace App\Infrastructure\Doctrine;

use App\Model\Document\Document;
use App\Model\Document\DocumentItem;
use App\Model\Document\DocumentNotEditable;
use App\Model\Document\DocumentStatus;
use App\Model\Document\DocumentVatSummary;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Doctrine\ORM\Event\PreUpdateEventArgs;


/**
 * Druhá pojistka neměnnosti nezávislá na službách: u dokladu, který je v DB zamčený (locked_at) nebo stornovaný,
 * smí flush změnit jen sloupce z Document::MutableAfterLock; u vystaveného nezamčeného dokladu nesmí změnit
 * sloupce z Document::ImmutableAfterIssue (číslo, řada, VS…). Změna/smazání položky (kromě samotné změny kategorie)
 * nebo smazání dokladu, který v DB není koncept a je zamčený, končí výjimkou. Rozhoduje stav uložený v DB (původní hodnoty z changesetu),
 * takže vystavení i zamknutí samotné projdou.
 */
final class DocumentImmutabilityListener
{
	public function preUpdate(PreUpdateEventArgs $args): void
	{
		$entity = $args->getObject();
		$em = $args->getObjectManager();
		if ($entity instanceof Document) {
			$status = $args->hasChangedField('status') ? self::status($args->getOldValue('status')) : $entity->getStatus();
			$lockedAt = $args->hasChangedField('lockedAt') ? $args->getOldValue('lockedAt') : $entity->getLockedAt();
			if ($status === DocumentStatus::Draft) {
				return;
			}
			$changed = array_keys($args->getEntityChangeSet());
			// soft delete nezamčeného vystaveného dokladu: uvolnění čísla (number → null) je povolená změna
			if ($lockedAt === null && $status === DocumentStatus::Issued && $args->hasChangedField('deletedAt') && $args->getOldValue('deletedAt') === null) {
				$changed = array_diff($changed, ['deletedAt', 'deletedNumber', 'number', 'updatedAt']);
			}
			$forbidden = $lockedAt !== null || $status === DocumentStatus::Cancelled
				? array_diff($changed, Document::MutableAfterLock)
				: array_intersect($changed, $entity->isReceived() ? Document::ImmutableAfterRecord : Document::ImmutableAfterIssue);
			if ($forbidden !== []) {
				throw new DocumentNotEditable('document.not_editable', ['fields' => implode(', ', $forbidden)]);
			}
		} elseif ($entity instanceof DocumentItem) {
			// kategorie položky je interní členění – smí se změnit i na zamčeném dokladu
			if (array_diff(array_keys($args->getEntityChangeSet()), ['category', 'updatedAt']) === []) {
				return;
			}
			$this->assertEditableDocument($em, $entity->getDocument());
		} elseif ($entity instanceof DocumentVatSummary) {
			$this->assertEditableDocument($em, $entity->getDocument());
		}
	}


	public function preRemove(PreRemoveEventArgs $args): void
	{
		$entity = $args->getObject();
		$em = $args->getObjectManager();
		if ($entity instanceof Document) {
			// doklad se maže jen jako koncept
			$status = $this->storedStatus($em, $entity);
			if ($status !== DocumentStatus::Draft) {
				throw DocumentNotEditable::notDraft($status);
			}
		} elseif ($entity instanceof DocumentItem) {
			$this->assertEditableDocument($em, $entity->getDocument());
		} elseif ($entity instanceof DocumentVatSummary) {
			$this->assertEditableDocument($em, $entity->getDocument());
		}
	}


	private function assertEditableDocument(EntityManagerInterface $em, Document $document): void
	{
		$status = $this->storedStatus($em, $document);
		if ($status === DocumentStatus::Draft) {
			return;
		}
		$uow = $em->getUnitOfWork();
		$changeSet = $uow->getEntityChangeSet($document);
		$lockedAt = array_key_exists('lockedAt', $changeSet) ? $changeSet['lockedAt'][0] : $document->getLockedAt();
		if ($lockedAt !== null || $status === DocumentStatus::Cancelled) {
			throw DocumentNotEditable::locked($status);
		}
	}


	/**
	 * Stav podle DB: mění-li se stav v tomto flushi, platí stará hodnota z changesetu
	 * (původní data UnitOfWork už v době preUpdate obsahují nové hodnoty).
	 */
	private function storedStatus(EntityManagerInterface $em, Document $document): DocumentStatus
	{
		$uow = $em->getUnitOfWork();
		if ($uow->isScheduledForInsert($document)) {
			return DocumentStatus::Draft;
		}
		$old = $uow->getEntityChangeSet($document)['status'][0] ?? null;
		return $old === null ? $document->getStatus() : self::status($old);
	}


	/** changeset nese u enum sloupců hodnotu (string) */
	private static function status(mixed $value): DocumentStatus
	{
		return $value instanceof DocumentStatus ? $value : DocumentStatus::from(is_scalar($value) ? (string) $value : '');
	}
}
