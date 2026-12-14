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
    public function findCarousel(): array
    {
        $sql = '
            SELECT g.id, g.title, g.description, f.filename_disk
            FROM galaxy g
            JOIN modeles_files mf ON mf.modeles_id = g.modele
            JOIN directus_files f ON f.id = mf.directus_files_id
            ORDER BY g.sort, g.id, mf.id
        ';

        $rows = $this->getEntityManager()->getConnection()
            ->executeQuery($sql)
            ->fetchAllAssociative();

        $carousel = [];
        foreach ($rows as $row) {
            $id = $row['id'];
            if (!isset($carousel[$id])) {
                $carousel[$id] = [
                    'title' => $row['title'],
                    'description' => $row['description'],
                    'files' => [],
                ];
            }
            $carousel[$id]['files'][] = ['filename_disk' => $row['filename_disk']];
        }

        return array_values($carousel);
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
