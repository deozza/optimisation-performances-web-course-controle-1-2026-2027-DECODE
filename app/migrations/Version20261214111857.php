<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214111857 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Optimize carousel database indexes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE INDEX IF NOT EXISTS idx_modeles_files_modeles_id
            ON modeles_files (modeles_id)'
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
            'DROP INDEX IF EXISTS idx_modeles_files_modeles_id'
        );
    }
}
