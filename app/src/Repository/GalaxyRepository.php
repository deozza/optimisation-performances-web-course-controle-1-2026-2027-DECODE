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
        $connection = $this->getEntityManager()->getConnection();

        $sql = <<<SQL
            SELECT
                g.id AS galaxy_id,
                g.title,
                g.description,
                df.id AS file_id,
                df.filename_disk
            FROM galaxy g
            LEFT JOIN modeles m
                ON g.modele = m.id
            LEFT JOIN modeles_files mf
                ON mf.modeles_id = m.id
            LEFT JOIN directus_files df
                ON mf.directus_files_id = df.id
            ORDER BY
                g.sort ASC NULLS LAST,
                g.id,
                mf.id
        SQL;

        $rows = $connection->fetchAllAssociative($sql);

        $carousel = [];

        foreach ($rows as $row) {
            $id = $row['galaxy_id'];

            if (!isset($carousel[$id])) {
                $carousel[$id] = [
                    'title' => $row['title'],
                    'description' => $row['description'],
                    'files' => [],
                ];
            }

            if ($row['file_id'] !== null) {
                $carousel[$id]['files'][] = [
                    'id' => $row['file_id'],
                    'filename_disk' => $row['filename_disk'],
                ];
            }
        }

        return array_values($carousel);
    }
}
