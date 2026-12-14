<?php

namespace App\Controller;

use App\Repository\GalaxyRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

final class CarouselController extends AbstractController
{
    #[Route('/carousel', name: 'app_carousel')]
    #[Cache(maxage: 3600, public: true)]
    public function index(GalaxyRepository $galaxyRepository): Response
    {
        $carousel = [];

        foreach ($galaxyRepository->findCarouselRows() as $row) {
            $carousel[$row['id']] ??= [
                'title' => $row['title'],
                'description' => $row['description'],
                'alt' => trim(html_entity_decode(strip_tags($row['title']), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                'files' => [],
            ];
            $carousel[$row['id']]['files'][] = ['filename_disk' => $row['filename_disk']];
        }

        return $this->render('carousel/index.html.twig', [
            'carousel' => $carousel
        ]);
    }
}
