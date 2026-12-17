<?php

namespace App\Controller\Cinema;

use App\Dto\FilmQuery;
use App\Entity\Film;
use App\Entity\Genrefilm;
use App\Enum\FilmTypeEnum;
use App\Form\FilmType;
use App\Form\FilterFilmsType;
use App\Helper\ApiRequester;
use App\Repository\FilmRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('', name: 'cinema', host: '%host_cinema%')]
#[IsGranted('ROLE_ADMIN')]
final class CinemaController extends AbstractController
{
    #[Route('/', name: '_home')]
    public function homeCine(Request $request, FilmRepository $filmRepository, #[MapQueryString] FilmQuery $query): Response
    {
        $films = $filmRepository->getFilmsRandom();

        $films = array_map(function($film) {
            $film['directors'] = array_unique(json_decode($film['directors'], true));
            $film['genres'] = array_unique(json_decode($film['genres'], true));
            $film['genres2'] = array_unique(json_decode($film['genres2'], true));
            return $film;
        }, $films);

        $form = $this->createForm(FilterFilmsType::class);
        $form->handleRequest($request);

        return $this->render('cinema/home.html.twig', [
           'films' => $films,
            'form_cinema' => $form,
        ]);
    }

    #[Route('/update/film/{id}', name: '_update_film', defaults: ['id' => 0])]
    #[IsGranted('ROLE_NO_ACCESS')]
    public function updateFilm(Request $request, EntityManagerInterface $em, ApiRequester $apiRequester, ?Film $film = null): Response
    {
        if ($film && $request->query->get('delete') == true) {
            $em->remove($film);
            $em->flush();
            $this->addFlash('success', 'Film supprimé. Si on peut appeler ça un film...');
            return $this->redirectToRoute('cinema_index');
        }

        $suggests = [];

        if ($film && $request->query->get('getInfos')) {
            $response = $apiRequester->sendRequest('tmdb', '/search/movie', [
                'query' => $request->query->get('altName') ?? $film->getName(),
            ]);


            if ($response->getStatusCode() === Response::HTTP_OK) {
                $response = json_decode($response->getContent(), true) ?? [];
                if (!empty($response['results'])) {
                    $responses = $response['results'];
                    if (!empty($responses)) {
                        foreach ($responses as $index => $item) {
                            if (!empty($item['release_date']) && new \DateTimeImmutable($item['release_date'])->format('Y') <= 2002) {
                                $info['year'] = new \DateTimeImmutable($item['release_date'])->format('Y');
                                $info['date'] = new \DateTimeImmutable($item['release_date']);
                            } elseif (new \DateTimeImmutable($item['release_date'])->format('Y') > 2002) {
                                continue;
                            }
                            $info['name'] = $item['title'];
                            $info['original_title'] = $item['original_title'];
                            $info['poster_path'] = $item['poster_path'];
                            $info['offset'] = $index;
                            $suggests[] = $info;
                        }
                    }
                } else {
                    $this->addFlash('warning', 'No suggests');
                }
            } else {
                $this->addFlash('danger', 'ERROR API on suggests');
            }
        }
        if ($film && $request->query->get('noRef') == 1) {
            $film->setYear(null)
                ->setDate(null)
                ->setOverview(null)
                ->setOriginalLanguage(null)
                ->setOriginalTitle(null)
                ->setTmdbId(null)
                ->setPosterPath(null)
                ->setBackdropPath(null)
                ->setPopularity(null)
                ->setGenres([]);
            $film->setVerified(true);
            $film->setNoref(true);
            $em->flush();
            $this->addFlash('success', 'Film no ref updated');
            return $this->redirectToRoute('cinema_update_film');
        }

        if ($film && $request->query->get('check') == 1) {
            $film->setVerified(true);
            $em->flush();
            $this->addFlash('success', 'Film updated');
            return $this->redirectToRoute('cinema_update_film');
        }

        if (!$film) {
            $film = $em->getRepository(Film::class)->findOneBy(['verified' => false, 'type' => FilmTypeEnum::FILM]);
            if (!$film) {
                $this->addFlash('warning', 'No more Resources, see u later');
                return $this->redirectToRoute('main_home');
            }
        }
        $genreLabels = $em->getRepository(Genrefilm::class)->findAll();
        $film->setGenresLabels($genreLabels);
        $film->setAltName($request->query->get('altName'));
        $form = $this->createForm(FilmType::class, $film);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $offset = $form->get('offset')->getData();
            $altName = $form->get('altName')->getData();
            $em->flush();
            return $this->redirectToRoute('cinema_get-film-ref', ['id' => $film->getId(), 'offset' => $offset - 1, 'altName' => $altName]);
        }

        return $this->render('cinema/index.html.twig', [
            'film' => $film,
            'form' => $form,
            'suggests' => $suggests,
        ]);
    }

    #[Route('/get-film-ref/{id}/{offset}', name: '_get-film-ref', requirements: ['id' => '\d+', 'offset' => '\d+'], defaults: ['offset' => 0])]
    #[IsGranted('ROLE_NO_ACCESS')]
    public function getFilmRef(Request $request, ApiRequester $apiRequester, EntityManagerInterface $em, Film $movie, ?int $offset): Response
    {
        while (true) {
            $response = $apiRequester->sendRequest('tmdb', '/search/movie', [
                'query' => $request->query->get('altName') ?? $movie->getName(),
            ]);


            if ($response->getStatusCode() === Response::HTTP_OK) {
                $response = json_decode($response->getContent(), true) ?? [];
                if (!empty($response['results'])) {
                    $response = $response['results'][$offset];
                    if (!empty($response['release_date']) && new \DateTimeImmutable($response['release_date'])->format('Y') > 2002) {
                        $offset++;
                        continue;
                    }
                    $movie->setYear(!empty($response['release_date']) ? new \DateTimeImmutable($response['release_date'])->format('Y') : null);
                    $movie->setDate(!empty($response['release_date']) ? new \DateTimeImmutable($response['release_date']) : null);
                    $movie->setOverview($response['overview']);
                    $movie->setOriginalTitle($response['original_title']);
                    $movie->setOriginalLanguage($response['original_language']);
                    $movie->setTmdbId($response['id']);
                    $movie->setPosterPath($response['poster_path']);
                    $movie->setBackdropPath($response['backdrop_path']);
                    $movie->setPopularity($response['popularity']);
                    $movie->setGenres($response['genre_ids']);

                    $em->flush();
                    $this->addFlash('success', 'Movie updated !');
                } else {
                    $this->addFlash('warning', 'No result');
                }
            } else {
                $this->addFlash('danger', 'ERROR API');
            }
            break;
        }

        return $this->redirectToRoute('cinema_update_film', ['id' => $movie->getId(), 'altName' => $request->query->get('altName')]);
    }

    #[Route('/film/{id}', name: '_film', requirements: ['id' => '\d+'])]
    public function detail(int $id, FilmRepository $filmRepository): Response
    {
        $film = $filmRepository->getFilmFull($id);

        $film['genres2'] = json_decode($film['genres2'], true);
        $film['country'] = json_decode($film['country'], true);
        $film['pictures'] = json_decode($film['pictures'], true);
        $film['direction'] = json_decode($film['direction'], true);
        $film['casting'] = json_decode($film['casting'], true);
        $film['prod'] = json_decode($film['prod'], true);

        return $this->render('cinema/detail2.html.twig', [
            'film' => $film,
        ]);
    }

    #[Route('/people/{id}', name: '_people', requirements: ['id' => '\d+'])]
    public function people(int $id, FilmRepository $filmRepository): Response
    {
        $films = $filmRepository->getFilmsByPeople($id);
        $films = array_map(function ($film) {
            $film['direction'] = json_decode($film['direction'], true);
            return $film;
        }, $films);

        return $this->render('cinema/people.html.twig', [
            'films' => $films,
        ]);
    }
}
