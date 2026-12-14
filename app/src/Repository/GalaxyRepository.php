<?php

namespace App\Repository;

use App\Entity\DirectusFiles;
use App\Entity\ModelesFiles;
use Doctrine\ORM\Query\Expr\Join;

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

    public function findCarouselRows(): array
    {
        return $this->createQueryBuilder('g')
            ->select('g.id AS galaxy_id', 'g.title', 'g.description', 'f.filename_disk')
            ->addSelect('LENGTH(mf.id) AS HIDDEN idLength')
            ->leftJoin(ModelesFiles::class, 'mf', Join::WITH, 'mf.modeles_id = g.modele')
            ->leftJoin(DirectusFiles::class, 'f', Join::WITH, 'f.id = mf.directus_files_id')
            ->orderBy('g.sort')
            ->addOrderBy('g.id')
            ->addOrderBy('idLength')
            ->addOrderBy('mf.id')
            ->getQuery()
            ->getArrayResult();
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
