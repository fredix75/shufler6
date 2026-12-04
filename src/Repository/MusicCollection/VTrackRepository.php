<?php

namespace App\Repository\MusicCollection;

use App\Dto\MusicQuery;
use App\Entity\MusicCollection\VTrack;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @extends ServiceEntityRepository<VTrack>
 */
class VTrackRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, VTrack::class);
    }

    public function findRandomVTracks(int $note = 4): array
    {
        $vTracks = $this->createQueryBuilder('vt')
            ->where('vt.note >= :note or vt.dataOrigin = :origin')
            ->andWhere('vt.youtubeKey IS NOT NULL')
            ->setParameter('note', $note)
            ->setParameter('origin', 'radial')
            ->getQuery()->getResult();

        for ($i = 0; $i < 5; $i++) {
            shuffle($vTracks);
        }

        return $vTracks;
    }

    public function getVTracks(MusicQuery $inputQuery, bool $hasYoutubeKey = true, string $dataOrigin = ''): QueryBuilder
    {

        $builder = $this->createQueryBuilder('vt');

        if ($dataOrigin) {
            $builder->andWhere('vt.dataOrigin = :dataOrigin')
                ->setParameter('dataOrigin', $dataOrigin);
        }

        if ($hasYoutubeKey) {
            $builder->andWhere('vt.youtubeKey IS NOT NULL')
            ->andWhere('vt.youtubeKey <> :nope')
            ->setParameter('nope', 'nope');
        }

        if ($inputQuery->auteur) {
            $builder->andWhere('vt.author LIKE :auteur OR vt.albumArtist LIKE :auteur')
                ->setParameter('auteur', '%' . $inputQuery->auteur . '%');
        }

        if ($inputQuery->album) {
            $builder->andWhere('vt.albumName LIKE :album')
                ->setParameter('album', '%' . $inputQuery->album . '%')
                ->addOrderBy('vt.numero', \SortDirection::Ascending);
        } else {
            $builder->addOrderBy('vt.title', \SortDirection::Ascending);
        }

        if (!empty($inputQuery->genres)) {
            $builder->andWhere('vt.kind IN (:genres)')
                ->setParameter('genres', implode(',', $inputQuery->genres));
        }

        if ($inputQuery->annee) {
            $annee = $inputQuery->annee;
            if (substr_count($annee, '-')) {
                $annee1 = (explode('-', $annee)[0] && is_numeric(explode('-', $annee)[0])) ? explode('-', $annee)[0] : 1;
                $annee2 = (explode('-', $annee)[1] && is_numeric(explode('-', $annee)[1])) ? explode('-', $annee)[1] : date('Y');
                if ($annee1 && $annee2) {
                    $builder->andWhere('vt.year >= :annee1 AND vt.year <= :annee2')
                        ->setParameter('annee1', $annee1)
                        ->setParameter('annee2', $annee2);
                }
            } elseif (is_numeric($annee)) {
                $builder->andWhere('vt.year = :annee')
                    ->setParameter('annee', $annee);
            }
        }

        if ($inputQuery->note) {
            $builder->andWhere('vt.note >= :note')
                ->setParameter('note', $inputQuery->note);
        }

        if ($inputQuery->search) {
            $builder->andWhere('vt.title LIKE :search OR vt.author LIKE :search OR vt.albumName LIKE :search OR vt.albumArtist LIKE :search')
                ->setParameter('search', '%' . $inputQuery->search . '%');
        }

        return $builder;
    }
}
