<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Model\Mail\DeliveryStatus;
use App\Model\Mail\DocumentDelivery;
use App\Model\Mail\MailFingerprint;
use App\Model\Mail\MailRepository;
use App\Model\Mail\MailSettings;
use App\Model\Mail\MailTemplate;
use App\Model\Mail\MailTemplateType;
use App\Model\Shared\NotFound;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\EntityManagerInterface;


final class DoctrineMailRepository implements MailRepository
{
	public function __construct(
		private readonly EntityManagerInterface $em,
	) {
	}


	public function findSettings(int $companyId): ?MailSettings
	{
		return $this->em->getRepository(MailSettings::class)->findOneBy(['company' => $companyId]);
	}


	public function findTemplate(int $companyId, MailTemplateType $type): ?MailTemplate
	{
		return $this->em->getRepository(MailTemplate::class)->findOneBy(['company' => $companyId, 'type' => $type]);
	}


	public function listTemplates(int $companyId): array
	{
		return $this->em->getRepository(MailTemplate::class)->findBy(['company' => $companyId], ['id' => 'ASC']);
	}


	public function listDeliveries(int $documentId): array
	{
		return $this->em->getRepository(DocumentDelivery::class)->findBy(['document' => $documentId], ['sentAt' => 'DESC', 'id' => 'DESC']);
	}


	public function countEmailsSince(int $companyId, \DateTimeImmutable $since): int
	{
		return (int) $this->em->getConnection()->fetchOne(
			"SELECT COUNT(*) FROM document_delivery dd JOIN document d ON d.id = dd.document_id
			WHERE d.company_id = ? AND dd.method = 'email' AND dd.sent_at >= ?",
			[$companyId, $since->format('Y-m-d H:i:s')],
		);
	}


	public function getDelivery(int $documentId, int $id): DocumentDelivery
	{
		return $this->em->getRepository(DocumentDelivery::class)->findOneBy(['id' => $id, 'document' => $documentId])
			?? throw NotFound::entity('document_delivery', $id);
	}


	public function countSent(array $documentIds): array
	{
		if ($documentIds === []) {
			return [];
		}
		$rows = $this->em->getConnection()->fetchAllKeyValue(
			'SELECT document_id, COUNT(*) FROM document_delivery WHERE document_id IN (?) AND status = ? GROUP BY document_id',
			[$documentIds, DeliveryStatus::Sent->value],
			[ArrayParameterType::INTEGER, ParameterType::STRING],
		);
		$out = [];
		foreach ($rows as $documentId => $count) {
			$out[(int) $documentId] = (int) $count;
		}
		return $out;
	}


	public function add(MailSettings|MailTemplate|DocumentDelivery|MailFingerprint $entity): void
	{
		$this->em->persist($entity);
	}


	public function remove(MailTemplate|MailFingerprint $entity): void
	{
		$this->em->remove($entity);
	}


	public function lockSettings(int $companyId): void
	{
		$this->em->getConnection()->fetchOne('SELECT id FROM mail_settings WHERE company_id = ? FOR UPDATE', [$companyId]);
	}


	public function lastFingerprint(int $companyId, string $fingerprint, \DateTimeImmutable $since): ?MailFingerprint
	{
		/** @var ?MailFingerprint */
		return $this->em->createQueryBuilder()
			->select('f')->from(MailFingerprint::class, 'f')
			->where('f.company = :company AND f.fingerprint = :fingerprint AND f.sentAt >= :since')
			->setParameter('company', $companyId)->setParameter('fingerprint', $fingerprint)->setParameter('since', $since)
			->orderBy('f.sentAt', 'DESC')->setMaxResults(1)
			->getQuery()->getOneOrNullResult();
	}


	public function purgeFingerprints(\DateTimeImmutable $before): void
	{
		$this->em->getConnection()->executeStatement('DELETE FROM mail_fingerprint WHERE sent_at < ?', [$before->format('Y-m-d H:i:s')]);
	}
}
