<?php

namespace App\Controller;

use App\Repository\GalaxyRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

final class CarouselController extends AbstractController
{
    // La page est identique pour tous les visiteurs : on laisse navigateur et proxy/CDN la garder 10 min.
    #[Route('/carousel', name: 'app_carousel')]
    #[Cache(public: true, maxage: 600, smaxage: 600)]
    public function index(GalaxyRepository $galaxyRepository): Response
    {
        return $this->render('carousel/index.html.twig', [
            'carousel' => $galaxyRepository->findCarouselItems(),
        ]);
    }
}
