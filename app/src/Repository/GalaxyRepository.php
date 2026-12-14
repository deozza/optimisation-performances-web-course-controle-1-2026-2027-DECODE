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

    public function findCarouselData(): array
    {
        $rows = $this->getEntityManager()->getConnection()->executeQuery(<<<'SQL'
            SELECT galaxy.id AS galaxy_id,
                   galaxy.title,
                   galaxy.description,
                   directus_files.filename_disk,
                   directus_files.width,
                   directus_files.height
            FROM galaxy
            LEFT JOIN modeles ON modeles.id = galaxy.modele
            LEFT JOIN modeles_files ON modeles_files.modeles_id = modeles.id
            LEFT JOIN directus_files ON directus_files.id = modeles_files.directus_files_id
            SQL)->fetchAllAssociative();

        $carousel = [];

        foreach ($rows as $row) {
            $galaxyId = $row['galaxy_id'];
            if (!isset($carousel[$galaxyId])) {
                $carousel[$galaxyId] = [
                    'title' => $row['title'],
                    'description' => $row['description'],
                    'files' => [],
                ];
            }

            if ($row['filename_disk'] !== null) {
                $carousel[$galaxyId]['files'][] = [
                    'filename_disk' => $row['filename_disk'],
                    'filename_webp' => 'optimized/' . pathinfo($row['filename_disk'], PATHINFO_FILENAME) . '.webp',
                    'thumbnail' => pathinfo($row['filename_disk'], PATHINFO_FILENAME) . '-thumb.webp',
                    'width' => $row['width'],
                    'height' => $row['height'],
                ];
            }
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
