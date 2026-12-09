<?php

namespace App\Controller;

use App\Entity\McpRequest;
use App\Entity\Request;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

#[Route('/api/tle')]
final class StatisticsController extends AbstractApiController
{
    protected const INTERVAL = 6;

    #[Route('/hits', name: 'tle_hits')]
    public function hits(EntityManagerInterface $em): Response
    {
        return new JsonResponse(
            $this->aggregateHits($em, Request::class),
            Response::HTTP_OK,
        );
    }

    #[Route('/mcp-hits', name: 'tle_mcp_hits')]
    public function mcpHits(EntityManagerInterface $em): Response
    {
        return new JsonResponse(
            $this->aggregateHits($em, McpRequest::class),
            Response::HTTP_OK,
        );
    }

    /**
     * Bucket request counts the same way as the API health series so both
     * curves share timestamps on the chart.
     *
     * @param class-string $entity
     *
     * @return array<string, int|string>
     */
    private function aggregateHits(EntityManagerInterface $em, string $entity): array
    {
        $newerThan = new \DateTime('now');
        $newerThan->setTime(0, 0);
        $newerThan->modify('-3 days');

        $qb = $em->createQueryBuilder();

        $qb->select(
            [
                'DATE_FORMAT(r.createdAt, \'%Y-%m-%d\') as date',
                'ROUND(CAST(DATE_FORMAT(r.createdAt, \'%H\') AS UNSIGNED) / :interval) as hour',
                'COUNT(r.id) as hits',
            ]
        );

        $qb
            ->from($entity, 'r')
            ->where('r.createdAt > :newerThan')
            ->setParameter('newerThan', $newerThan)
            ->groupBy('date, hour')
            ->setParameter('interval', self::INTERVAL);

        $result = $qb->getQuery()->getResult();

        $response = [];
        foreach ($result as $key => &$item) {
            if ('0' === $item['hour']) {
                $previousKey = $key - 1;
                if (isset($result[$previousKey])) {
                    $result[$previousKey]['hits'] = $item['hits'];
                }

                unset($result[$key]);
            }

            $date = new \DateTime($item['date']);
            $date->setTime((int) $item['hour'] * self::INTERVAL, 0);

            $response[$date->format(\DateTimeInterface::ATOM)] = $item['hits'];
        }

        return $response;
    }
}
