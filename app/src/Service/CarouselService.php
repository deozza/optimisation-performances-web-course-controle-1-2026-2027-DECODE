<?php

namespace App\Service;

use App\Repository\GalaxyRepository;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

final class CarouselService
{
    private const CACHE_KEY = 'carousel.data.v1';

    private const CACHE_TTL = 300;

    public function __construct(
        private readonly GalaxyRepository $galaxyRepository,
        private readonly CacheInterface $cache
    ) {
    }

    /**
     * Retourne les données du carousel depuis
     * le cache ou la base de données.
     */
    public function getCarousel(): array
    {
        return $this->cache->get(
            self::CACHE_KEY,
            function (ItemInterface $item): array {

                $item->expiresAfter(self::CACHE_TTL);

                return $this->galaxyRepository->findCarouselData();
            }
        );
    }

    /**
     * Invalide le cache après modification du catalogue.
     */
    public function invalidate(): void
    {
        $this->cache->delete(self::CACHE_KEY);
    }
}
