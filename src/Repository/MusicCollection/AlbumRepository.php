<?php

namespace App\Repository\MusicCollection;

use App\Dto\MusicQuery;
use App\Entity\MusicCollection\Album;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Album>
 *
 * @method Album|null find($id, $lockMode = null, $lockVersion = null)
 * @method Album|null findOneBy(array $criteria, array $orderBy = null)
 * @method Album[]    findAll()
 * @method Album[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class AlbumRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Album::class);
    }

    public function save(Album $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(Album $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function getAlbums(MusicQuery $inputQuery): QueryBuilder
    {
        $query = $this->createQueryBuilder('a');

        if ($inputQuery->search) {
            $orModule = $query->expr()
                ->orx()
                ->add($query->expr()
                    ->like('a.auteur', ':search'))
                ->add($query->expr()
                    ->like('a.name', ':search'));

            $query->andWhere($orModule)
                ->setParameter(':search', '%'.$inputQuery->search.'%');
        }

        if ($inputQuery->auteur) {
            $query->andWhere('a.auteur like :auteur')
                ->setParameter('auteur', '%'.$inputQuery->auteur.'%');
        }

        if ($inputQuery->album) {
            $query->andWhere('a.name like :album')
            ->setParameter('album', '%'.$inputQuery->album.'%');
        }

        if (!empty($inputQuery->genres)) {
            $genreModule = $query->expr()
                ->orx();
            foreach ($inputQuery->genres as $i => $g) {
                $genreModule->add($query->expr()->eq('a.genre', ":genre$i"));
                $query->setParameter("genre$i", $g);
            }
            $query->andWhere($genreModule);
        }

        if ($inputQuery->annee) {
            $annee = $inputQuery->annee;
            if (substr_count($annee, '-')) {
                $annee1 = (explode('-', $annee)[0] && is_numeric(explode('-', $annee)[0])) ? explode('-', $annee)[0] : 1;
                $annee2 = (explode('-', $annee)[1] && is_numeric(explode('-', $annee)[1])) ? explode('-', $annee)[1] : date('Y');
                if ($annee1 && $annee2) {
                    $query->andWhere('a.annee >= :annee1')->setParameter(':annee1', $annee1);
                    $query->andWhere('a.annee <= :annee2')->setParameter(':annee2', $annee2);
                }
            } elseif (is_numeric($annee)) {
                $query->andWhere('a.annee = :annee')->setParameter('annee', $annee);
            }
        }

        return $query;
    }
}
