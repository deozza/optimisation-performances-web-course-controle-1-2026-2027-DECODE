<?php

namespace App\Controller;

use App\Repository\DirectusFilesRepository;
use App\Repository\GalaxyRepository;
use App\Repository\ModelesFilesRepository;
use App\Repository\ModelesRepository;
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
            $carousel[$id] ??= [
                'title' => $row['title'],
                'description' => $row['description'],
                'files' => [],
            ];

            if ($row['filename_disk'] !== null) {
                $carousel[$id]['files'][] = ['filename_disk' => $row['filename_disk']];
            }
        }

        $response = $this->render('carousel/index.html.twig', [
            'carousel' => $carousel,
        ]);
        $response->setPublic();
        $response->setMaxAge(300);

        return $response;
    }
}
