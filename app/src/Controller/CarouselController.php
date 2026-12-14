<?php

namespace App\Controller;

use App\Repository\GalaxyRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CarouselController extends AbstractController
{
    #[Route('/carousel', name: 'app_carousel')]
    public function index(GalaxyRepository $galaxyRepository): Response
    {
        $carousel = [];

        foreach ($galaxyRepository->findCarouselRows() as $row) {
            $id = $row['galaxy_id'];
            if (!isset($carousel[$id])) {
                $carousel[$id] = [
                    'title' => $row['title'],
                    'description' => $row['description'],
                    'files' => [],
                ];
            }

            if (null !== $row['filename_disk'] && '' !== $row['filename_disk']) {
                $carousel[$id]['files'][] = [
                    'filename_disk' => $row['filename_disk'],
                ];
            }
        }

        $sizesPath = $this->getParameter('kernel.project_dir').'/assets/img-opt/sizes.json';
        $imageSizes = [];
        if (is_file($sizesPath)) {
            $decoded = json_decode((string) file_get_contents($sizesPath), true);
            if (is_array($decoded)) {
                $imageSizes = $decoded;
            }
        }

        return $this->render('carousel/index.html.twig', [
            'carousel' => array_values($carousel),
            'image_sizes' => $imageSizes,
        ]);
    }
}
