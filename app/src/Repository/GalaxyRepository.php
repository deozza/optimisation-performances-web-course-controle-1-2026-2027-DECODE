<?php

namespace App\Repository;

use App\Entity\Galaxy;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Galaxy>
 */
class GalaxyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Galaxy::class);
    }

    /**
     * @return list<array{title: string, description: string, files: list<array{filename_disk: string}>}>
     */
    public function findCarouselItems(): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(<<<'SQL'
            SELECT g.id, g.title, g.description, df.filename_disk
            FROM galaxy g
            LEFT JOIN modeles_files mf ON mf.modeles_id = g.modele
            LEFT JOIN directus_files df ON df.id = mf.directus_files_id
            ORDER BY g.sort NULLS LAST, g.id, mf.id
            SQL);

        $items = [];
        foreach ($rows as $row) {
            $items[$row['id']] ??= [
                'title' => $row['title'],
                'description' => $row['description'],
                'files' => [],
            ];
            if (null !== $row['filename_disk']) {
                $items[$row['id']]['files'][] = ['filename_disk' => $row['filename_disk']];
            }
        }

        return array_values($items);
    }

    //    /**
    //     * @return Galaxy[] Returns an array of Galaxy objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('g')
    //            ->andWhere('g.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('g.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Galaxy
    //    {
    //        return $this->createQueryBuilder('g')
    //            ->andWhere('g.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
