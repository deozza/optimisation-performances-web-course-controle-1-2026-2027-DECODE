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

        foreach($galaxyRepository->findCarouselRows() as $row) {
            $id = $row['id'];
            $carousel[$id]['title'] = $row['title'];
            $carousel[$id]['name'] = html_entity_decode(strip_tags($row['title']));
            $carousel[$id]['description'] = $row['description'];
            $carousel[$id]['files'][] = ['id' => $row['file_id']];
        }
        
        return $this->render('carousel/index.html.twig', [
            'carousel' => $carousel
        ]);
    }
}
