<?php

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Finder\Finder;

#[AsCommand(
    name: 'app:images:resize',
    description: 'Génère les WebP 1200 px et 160 px utilisés par /carousel',
)]
final class ResizeCarouselImagesCommand extends Command
{
    private const LARGE_WIDTH = 1200;
    private const THUMB_WIDTH = 160;
    private const QUALITY = 75;

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        ini_set('memory_limit', '512M');

        $io = new SymfonyStyle($input, $output);
        $sourceDir = $this->projectDir.'/assets/img';
        $targetDir = $this->projectDir.'/assets/img-opt';

        if (!is_dir($sourceDir)) {
            $io->error(sprintf('Dossier introuvable : %s', $sourceDir));

            return Command::FAILURE;
        }

        if (!function_exists('imagewebp')) {
            $io->error('GD ne peut pas écrire de WebP dans cette image PHP.');

            return Command::FAILURE;
        }

        if (!is_dir($targetDir) && !mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
            $io->error(sprintf('Impossible de créer %s', $targetDir));

            return Command::FAILURE;
        }

        $files = iterator_to_array(
            (new Finder())
                ->files()
                ->in($sourceDir)
                ->depth('== 0')
                ->name('/\.(jpe?g|png|webp)$/i')
                ->sortByName()
        );

        $sizes = [];
        $io->progressStart(count($files));

        foreach ($files as $file) {
            $stem = pathinfo($file->getFilename(), PATHINFO_FILENAME);
            $sourcePath = $file->getPathname();
            $sizes[$stem] = [
                'large' => $this->writeVariant($sourcePath, $targetDir.'/'.$stem.'-1200.webp', self::LARGE_WIDTH),
                'thumb' => $this->writeVariant($sourcePath, $targetDir.'/'.$stem.'-160.webp', self::THUMB_WIDTH),
            ];
            $io->progressAdvance();
        }

        $io->progressFinish();

        $manifest = $targetDir.'/sizes.json';
        file_put_contents($manifest, json_encode($sizes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $io->success(sprintf('%d images écrites dans %s', count($sizes), $targetDir));

        return Command::SUCCESS;
    }

    /**
     * @return array{width: int, height: int}
     */
    private function writeVariant(string $sourcePath, string $destination, int $maxWidth): array
    {
        if (is_file($destination) && filesize($destination) > 0 && filemtime($destination) >= filemtime($sourcePath)) {
            $info = getimagesize($destination);
            if (false !== $info) {
                return ['width' => $info[0], 'height' => $info[1]];
            }
        }

        $contents = file_get_contents($sourcePath);
        if (false === $contents) {
            throw new \RuntimeException(sprintf('Lecture impossible : %s', $sourcePath));
        }

        $source = imagecreatefromstring($contents);
        unset($contents);
        if (false === $source) {
            throw new \RuntimeException(sprintf('Format illisible : %s', $sourcePath));
        }

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $targetWidth = min($maxWidth, $sourceWidth);
        $targetHeight = max(1, (int) round($sourceHeight * ($targetWidth / $sourceWidth)));

        $scaled = imagescale($source, $targetWidth, $targetHeight, IMG_BICUBIC);
        imagedestroy($source);
        if (false === $scaled) {
            throw new \RuntimeException(sprintf('Redimensionnement impossible : %s', $sourcePath));
        }

        imagepalettetotruecolor($scaled);
        imagealphablending($scaled, true);
        imagesavealpha($scaled, true);

        if (!imagewebp($scaled, $destination, self::QUALITY)) {
            imagedestroy($scaled);
            throw new \RuntimeException(sprintf('Écriture WebP impossible : %s', $destination));
        }

        $width = imagesx($scaled);
        $height = imagesy($scaled);
        imagedestroy($scaled);

        return ['width' => $width, 'height' => $height];
    }
}
