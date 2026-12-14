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
     * Charge tous les items publiés du carousel et leurs fichiers en une seule requête JOIN.
     *
     * @return list<array{title: string, description: string, files: list<array{filename_disk: string, width: ?int, height: ?int}>}>
     */
    public function findCarouselItems(): array
    {
        $sql = <<<'SQL'
            SELECT
                g.id AS galaxy_id,
                g.title,
                g.description,
                df.filename_disk,
                df.width,
                df.height
            FROM galaxy g
            INNER JOIN modeles_files mf ON mf.modeles_id = g.modele
            INNER JOIN directus_files df ON df.id = mf.directus_files_id
            WHERE g.status = :status
            ORDER BY g.sort ASC NULLS LAST, g.id ASC, mf.id ASC
        SQL;

        $rows = $this->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative($sql, ['status' => 'published']);

        $carousel = [];
        foreach ($rows as $row) {
            $id = $row['galaxy_id'];
            if (!isset($carousel[$id])) {
                $cleanText = static fn (string $html): string => trim(
                    preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? ''
                );

                $carousel[$id] = [
                    'title' => $row['title'],
                    'plain_title' => $cleanText($row['title']),
                    'description' => $row['description'],
                    'files' => [],
                ];
            }

            $carousel[$id]['files'][] = [
                'filename_disk' => $row['filename_disk'],
                'webp' => pathinfo($row['filename_disk'], PATHINFO_FILENAME) . '.webp',
                'width' => $row['width'] !== null && $row['width'] !== '' ? (int) $row['width'] : null,
                'height' => $row['height'] !== null && $row['height'] !== '' ? (int) $row['height'] : null,
            ];
        }

        return array_values($carousel);
    }
}
