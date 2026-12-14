<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Index sur les colonnes de jointure utilisées par la page /carousel
 * (galaxy.modele -> modeles.id, modeles_files.modeles_id / directus_files_id).
 * Les clés primaires sont déjà indexées ; ces trois colonnes ne l'étaient pas.
 */
final class Version20261214090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Index de jointure pour la page /carousel';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_galaxy_modele ON galaxy (modele)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_modeles_files_modeles_id ON modeles_files (modeles_id)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_modeles_files_directus_files_id ON modeles_files (directus_files_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS idx_galaxy_modele');
        $this->addSql('DROP INDEX IF EXISTS idx_modeles_files_modeles_id');
        $this->addSql('DROP INDEX IF EXISTS idx_modeles_files_directus_files_id');
    }
}
