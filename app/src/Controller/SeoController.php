<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class SeoController extends AbstractController
{
    #[Route('/robots.txt', name: 'app_robots', format: 'txt')]
    public function robots(): Response
    {
        return $this->render('seo/robots.txt.twig');
    }

    #[Route('/sitemap.xml', name: 'app_sitemap', format: 'xml')]
    public function sitemap(): Response
    {
        return $this->render('seo/sitemap.xml.twig');
    }
}