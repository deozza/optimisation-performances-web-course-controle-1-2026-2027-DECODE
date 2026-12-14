<?php

namespace App\Controller;

//use App\Repository\DirectusFilesRepository;
use App\Repository\GalaxyRepository;
//use App\Repository\ModelesFilesRepository;
//use App\Repository\ModelesRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CarouselController extends AbstractController
{
    #[Route('/carousel', name: 'app_carousel')]
    public function index(GalaxyRepository $galaxyRepository): Response
    {
        $response = $this->render('carousel/index.html.twig', [
            'carousel' => $galaxyRepository->findCarousel(),
        ]);

        $response->setPublic();
        $response->setMaxAge(3600);

        return $response;
    }
}
