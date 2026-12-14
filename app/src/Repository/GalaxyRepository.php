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
     * Une seule requête pour /carousel : titre, description et fichier, dans l'ordre d'affichage.
     *
     * @return list<array{galaxy_id: string, title: string, description: string, filename_disk: string|null}>
     */
    public function findCarouselRows(): array
    {
        return $this->getEntityManager()->getConnection()->fetchAllAssociative(<<<'SQL'
            SELECT g.id AS galaxy_id, g.title, g.description, f.filename_disk
            FROM galaxy g
            INNER JOIN modeles m ON m.id = g.modele
            INNER JOIN modeles_files mf ON mf.modeles_id = m.id
            INNER JOIN directus_files f ON f.id = mf.directus_files_id
            WHERE g.status = :status
            ORDER BY g.sort, mf.id
            SQL, ['status' => 'published']);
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
