<?php

namespace App\Controller;

use App\Dto\AlbumInput;
use App\Dto\MusicQuery;
use App\Entity\MusicCollection\Album;
use App\Entity\MusicCollection\CloudAlbum;
use App\Form\AlbumFormType;
use App\Form\CloudAlbumFormType;
use App\Form\FilterVTrackType;
use App\Helper\ApiRequester;
use App\Helper\MusicHelper;
use App\Repository\MusicCollection\AlbumRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\UX\Pagination\PaginatorInterface;

#[Route('/music/album', name: 'music_album')]
#[IsGranted('ROLE_ADMIN')]
final class AlbumController extends AbstractController
{
    #[Route('/edit/{id}', name: '_edit', requirements: ['id' => '\d+'])]
    public function editAlbum(Album $album, Request $request, AlbumRepository $albumRepository, #[MapRequestPayload] AlbumInput $input): Response
    {
        if ($input->albumkey) {
            $album->setYoutubeKey($input->albumkey);
            $albumRepository->save($album, true);

            return $this->redirectToRoute('music_albums');
        }

        if ($input->albumpicture) {
            $album->setPicture($input->albumpicture);
            $albumRepository->save($album, true);

            return $this->redirectToRoute('music_albums');
        }

        $form = $this->createForm(AlbumFormType::class, $album, [
            'action' => $this->generateUrl(
                $request->attributes->get('_route'),
                $request->attributes->get('_route_params')
            ),
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $album->setYoutubeKey($input->youtubeKey);
            $album->setPicture($input->picture);
            $albumRepository->save($album, true);

            return new Response(json_encode([
                'youtube_key' => $album->getYoutubeKey(),
                'picture' => $album->getPicture(),
                'id' => $album->getId(),
            ]), Response::HTTP_OK);
        }

        return $this->render('music/album_edit.html.twig', [
            'album' => $album,
            'form' => $form
        ]);
    }

    #[Route('/cloud/edit/{id}', name: '_cloud_edit',requirements: ['id' => '\d+'], defaults: ['id' => null])]
    public function edit(?CloudAlbum $album, Request $request, EntityManagerInterface $em, ApiRequester $apiRequester): Response
    {
        $album = $album ?? new CloudAlbum();
        if ($request->request->get('cloudalbumkey')) {
            $album->setYoutubeKey($request->request->get('cloudalbumkey'));
        }
        $form = $this->createForm(CloudAlbumFormType::class, $album);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if (empty($album->getPicture())) {
                try {
                    $response = $apiRequester->sendRequest('last_fm', '', [
                        'artist'   => $album->getAuteur(),
                        'album'   => $album->getName(),
                        'method' => 'album.getInfo',
                    ]);
                    $response = json_decode($response->getContent(), true) ?? [];
                    $album->setPicture($response['album'] ? $response['album']['image'][4]['#text'] : '');
                } catch(\Exception $e) {
                    // pas grave, on fait rien
                }
            }
            $em->persist($album);
            $em->flush();
            $this->addFlash('success', 'Un album a été crée');
            return $this->redirectToRoute('music_cloud-all', ['mode' => 'albums']);
        }

        return $this->render('music/cloud-album_edit.html.twig', [
            'form' => $form,
            'cloudAlbum' => $album,
        ]);
    }

    #[Route('/cloud/delete/{id}', name: '_cloud_delete', requirements: ['id' => '\d+'])]
    #[IsCsrfTokenValid(new Expression('"delete" ~ args["cloudAlbum"].getId()'), tokenKey: '_token')]
    public function deleteCloudTrack(CloudAlbum $cloudAlbum, EntityManagerInterface $em): Response
    {
        $em->remove($cloudAlbum);
        $em->flush();
        $this->addFlash('success', 'Un album a été supprimée');

        return $this->redirectToRoute('music_cloud-all', ['mode' => 'albums']);
    }

    #[Route('s/{page}', name: 's', requirements: ['page' => '\d+'], defaults: ['page' => 1])]
    public function getAlbums(#[MapQueryString] MusicQuery $query, Request $request, AlbumRepository $albumRepository, MusicHelper $musicHelper, PaginatorInterface $paginator): Response
    {
        $params = $musicHelper->handleParams($query);

        $form = $this->createForm(FilterVTrackType::class, $params, ['mode' => 'album']);
        $form->handleRequest($request);

        $max = $this->getParameter('music_collection')['max_nb_albums'];

        if (false === $params['random']) {
            $albums = $paginator
                ->query($albumRepository->getAlbums($params)->orderBy('a.name'))
                ->perPage($max)
                ->throwOnOutOfRange()
                ->paginate();
        } else {
            $albums = $albumRepository->getAlbums($params)->getQuery()->getResult();
            shuffle($albums);
            $albums = array_slice($albums, 0, $max);
        }

        return $this->render('music/albums.html.twig', [
            'albums' => $albums,
            'form_track' => $form,
        ]);
    }
}
