<?php

namespace App\Controller;

use App\Service\CarouselService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CarouselController extends AbstractController
{
    #[Route('/carousel', name: 'app_carousel')]
    public function index(
        CarouselService $carouselService
    ): Response {
        return $this->render('carousel/index.html.twig', [
            'carousel' => $carouselService->getCarousel(),
        ]);
    }
}
