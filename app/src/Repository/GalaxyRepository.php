<?php

namespace App\Repository;

use App\Entity\Galaxy;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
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
     * Données de la page /carousel en 2 requêtes SQL au lieu de 1 + 21 + 21 + 121 = 164 (problème N+1).
     *
     * 1. les galaxies (même lecture que l'ancien findAll(), donc même ordre d'affichage) ;
     * 2. tous les fichiers de tous les modèles concernés, en une seule requête avec JOIN.
     *
     * On ne récupère que les colonnes affichées, sous forme de tableaux : pas d'hydratation
     * de ~160 entités Doctrine.
     *
     * @return list<array{title: string, description: string, files: list<string>}>
     *         "files" : noms de fichiers sans extension (pour retrouver assets/img/optimized/*)
     */
    public function findCarouselItems(): array
    {
        $connection = $this->getEntityManager()->getConnection();

        $galaxies = $connection->fetchAllAssociative('SELECT modele, title, description FROM galaxy');
        if ([] === $galaxies) {
            return [];
        }

        $modeleIds = array_values(array_unique(array_column($galaxies, 'modele')));
        $rows = $connection->fetchAllAssociative(
            'SELECT mf.modeles_id, d.filename_disk
               FROM modeles_files mf
               JOIN directus_files d ON d.id = mf.directus_files_id
              WHERE mf.modeles_id IN (:ids)
              ORDER BY LENGTH(mf.id), mf.id',
            ['ids' => $modeleIds],
            ['ids' => ArrayParameterType::STRING],
        );

        $filesByModele = [];
        foreach ($rows as $row) {
            $filesByModele[$row['modeles_id']][] = pathinfo($row['filename_disk'], PATHINFO_FILENAME);
        }

        return array_map(static fn (array $galaxy): array => [
            'title' => $galaxy['title'],
            'description' => $galaxy['description'],
            'files' => $filesByModele[$galaxy['modele']] ?? [],
        ], $galaxies);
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
