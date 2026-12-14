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

        foreach($galaxyRepository->findCarousel() as $row) {
            $id = $row['id'];
            $carousel[$id] ??= [
                'title' => $row['title'],
                'description' => $row['description'],
                'files' => [],
            ];
            $carousel[$id]['files'][] = ['filename_disk' => $row['filename_disk']];
        }

        return $this->render('carousel/index.html.twig', [
            'carousel' => array_values($carousel),
        ]);
    }
}
