<?php

namespace App\Repository\MusicCollection;

use App\Entity\MusicCollection\Track;
use App\Trait\SqlTrait;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\Query\Filter\SQLFilter;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Track>
 *
 * @method Track|null find($id, $lockMode = null, $lockVersion = null)
 * @method Track|null findOneBy(array $criteria, array $orderBy = null)
 * @method Track[]    findAll()
 * @method Track[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class TrackRepository extends ServiceEntityRepository
{
    use SqlTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Track::class);
    }

    public function save(Track $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(Track $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function getTracksByAlbum(string $artiste, string $album): array
    {
        return $this->createQueryBuilder('t')
            ->andWhere('t.artiste =  :artiste')
            ->setParameter(':artiste', $artiste)
            ->andWhere('t.album = :album')
            ->setParameter(':album', $album)
            ->orderBy('t.numero', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function getTracksAjax(
        ?string $query,
        int $page = 0,
        ?int $max = null,
        string $sort = 'titre',
        ?string $dir = 'ASC'
    ): array
    {
        $qb = $this->createQueryBuilder('t');

        if ($query) {
            $qb->andWhere('t.auteur like :query OR t.artiste like :query OR t.titre like :query OR t.album like :query')
                ->setParameter(':query', "%" . $query . "%");
        }
        $direction = strtoupper($dir) === 'ASC' ? \SortDirection::Ascending : \SortDirection::Descending;
        $qb->orderBy('t.' . $sort, $direction);

        if ($sort !== 'annee') {
            $qb->addOrderBy('t.annee', $direction);
        }

        if ($sort !== 'album') {
            $qb->addOrderBy('t.album', $direction);
        }

        if ($sort !== 'auteur') {
            $qb->addOrderBy('t.auteur', $direction);
        }

        if ($sort !== 'artiste') {
            $qb->addOrderBy('t.artiste', $direction);
        }

        $qb->addOrderBy('t.numero', $direction);

        if ($sort !== 'titre')
            $qb->addOrderBy('t.titre', $direction);

        if ($max) {
            $qb->setMaxResults($max)
                ->setFirstResult($page * $max);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @throws Exception
     */
    public function getTracksByAlbumsAjax(
        ?string $query,
        int $page = 0,
        ?int $max = null,
        string $sort = 'album',
        ?string $dir = 'ASC',
    ): array
    {
        $params[':sort'] = $sort;
        $params[':dir'] = $dir;
        $conn = $this->getEntityManager()->getConnection();
        $jsonArrayAgg = $this->jsonArrayAgg($conn->getDatabasePlatform());

        $rawSQL = <<<SQL
SELECT a.id as id, t.album, t.artiste, a.youtube_key as youtubeKey, $jsonArrayAgg(t.annee) as annees, $jsonArrayAgg(t.genre) as genres
FROM piece t
SQL;
        $rawSQL .= ' JOIN album a on a.auteur=t.artiste and a.name=t.album WHERE t.data_type = 1';
        if ($query) {
            $rawSQL .= ' AND (artiste like "%'.$query.'%" OR album like "%'.$query.'%")';
            $params[':query'] = '%'.$query.'%';
        }
        $rawSQL .= " GROUP BY a.id, album, artiste, a.youtube_key ORDER BY $sort $dir";

        // TODO Gérer les params à bind (j s p pqoi ca marche pas)

        if ($sort !== 'album') {
            $rawSQL .= " ,album ".$dir;
        }
        if ($sort !== 'artiste') {
            $rawSQL .= " ,artiste ".$dir;
        }
        if ($max) {
            $offset = $page ? $page * $max - 1 : 0;
            $rawSQL .= " LIMIT $max OFFSET $offset ";
            $params[':max'] = $max;
            $params[':offset'] = $offset;
        }

        $stmt = $conn->prepare($rawSQL);

        foreach($params as $param => $value) {
            //$stmt->bindValue($param, $value, ParameterType::STRING);
        }

        return $stmt->executeQuery()->fetchAllAssociative();
    }

    /**
     * @throws Exception
     */
    function resetChecks() {
        $conn = $this->getEntityManager()->getConnection();
        $rawSQL = 'UPDATE piece set is_check = FALSE WHERE data_type = 1';
        $conn->executeQuery($rawSQL);
    }

    //TODO A modifier pour élargir la recherche
    function searchAjax(string $search): array
    {
        $auteurs = $this->createQueryBuilder('t')
            ->select('t.auteur')
            ->andWhere('t.auteur like :search')
            ->setParameter('search', '%' . $search . '%')
            ->orderBy('t.auteur', \SortDirection::Ascending)
            ->groupBy('t.auteur')
            ->setMaxResults(3)
            ->getQuery()
            ->getResult();

        $titres = $this->createQueryBuilder('t')
            ->select('t.titre')
            ->andWhere('t.titre like :search')
            ->setParameter('search', '%' . $search . '%')
            ->orderBy('t.titre', \SortDirection::Ascending)
            ->groupBy('t.titre')
            ->setMaxResults(3)
            ->getQuery()
            ->getResult();

        $albums = $this->createQueryBuilder('t')
            ->select('t.album')
            ->andWhere('t.album like :search')
            ->setParameter('search', '%' . $search . '%')
            ->orderBy('t.album', \SortDirection::Ascending)
            ->groupBy('t.album')
            ->setMaxResults(3)
            ->getQuery()
            ->getResult();

        $suggestions = [];

        foreach ($auteurs as $auteur) {
            $suggestions[] = $auteur['auteur'];
        }
        foreach ($titres as $titre) {
            if (\in_array($titre['titre'], $suggestions)) {
                continue;
            }
            $suggestions[] = $titre['titre'];
        }
        foreach ($albums as $album) {
            if (\in_array($album['album'], $suggestions)) {
                continue;
            }
            $suggestions[] = $album['album'];
        }

        return $suggestions;
    }

    //TODO A modifier pour élargir ??
    public function getTracksByCountry(): array
    {
        $conn = $this->getEntityManager()->getConnection();
        $rawSql = "SELECT count(*), pays FROM piece GROUP BY pays ORDER BY pays";
        $stmt = $conn->prepare($rawSql);

        return $stmt->executeQuery()->fetchAllAssociative();
    }

//    /**
//     * @return Track[] Returns an array of Track objects
//     */
//    public function findByExampleField($value): array
//    {
//        return $this->createQueryBuilder('t')
//            ->andWhere('t.exampleField = :val')
//            ->setParameter('val', $value)
//            ->orderBy('t.id', 'ASC')
//            ->setMaxResults(10)
//            ->getQuery()
//            ->getResult()
//        ;
//    }

//    public function findOneBySomeField($value): ?Track
//    {
//        return $this->createQueryBuilder('t')
//            ->andWhere('t.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}
