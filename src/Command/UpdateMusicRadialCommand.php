<?php

namespace App\Command;

use App\Entity\MusicCollection\Track;
use App\Helper\ApiRequester;
use App\Helper\VideoHelper;
use App\Repository\RadialRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\RedirectionExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;

#[AsCommand(
    name: 'shufler:update-music-radial',
    description: 'Search key for radial tracks',
)]
class UpdateMusicRadialCommand extends Command
{

    public function __construct(
        private readonly EntityManagerInterface          $entityManager,
        private readonly RadialRepository                $radialRepository,
        private readonly ApiRequester                    $apiRequester,
        private readonly Filesystem                      $filesystem,
        #[Autowire('%import_directory%')] private string $dir,
        ?string                                          $name = null
    )
    {
        parent::__construct($name);
    }

    /**
     * @throws RedirectionExceptionInterface
     * @throws RuntimeError
     * @throws LoaderError
     * @throws ClientExceptionInterface
     * @throws TransportExceptionInterface
     * @throws SyntaxError
     * @throws ServerExceptionInterface
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $maxId = $this->handleFile($output);

        $maxId = 190000;
        if ($maxId) {
            $this->matchNewFiles($maxId);
        }

        $tracks = $this->radialRepository
            ->createQueryBuilder('r')
            ->select('r.author', 'r.name')
            ->distinct()
            ->addSelect('r.year')
            ->andWhere("r.youtubeKey IS NULL")
            ->setMaxResults(200)
            ->orderBy('r.year', 'DESC')
            ->getQuery()->getResult();

        $i = $nbNope = 0;

        foreach ($tracks as $track) {
            try {
                $search = $track['author'] . ' ' . $track['name'];
                $response = $this->apiRequester->sendRequest(VideoHelper::YOUTUBE, '/search', [
                    'q' => $search,
                ]);

                $track = $this->radialRepository->findOneBy(['author' => $track['author'], 'name' => $track['name']]);
                if ($response->getStatusCode() === Response::HTTP_OK) {
                    $resultYouTube = json_decode($response->getContent(), true)['items'] ?? [];
                    if (!empty($resultYouTube[0]['id']['videoId'])) {
                        $track->setYoutubeKey($resultYouTube[0]['id']['videoId']);
                    } else {
                        $track->setYoutubeKey('nope');
                        $nbNope++;
                    }
                    $i++;
                } elseif ($response->getStatusCode() === Response::HTTP_NOT_FOUND) {
                    $track->setYoutubeKey('nope');
                    $nbNope++;
                } else {
                    break;
                }
            } catch (\Exception $e) {
                $output->writeln($e->getMessage());
                break;
            }
        }
        $this->entityManager->flush();

        $now = new \DateTime();
        $output->writeln(sprintf('%s: %d tracks updated, %d ignorés', $now->format('d-m-Y G:i:s'), $i, $nbNope));

        return Command::SUCCESS;
    }

    protected function handleFile(OutputInterface $output): int|bool
    {
        $files = [];
        $dir = $this->dir . '/radial';
        if (is_dir($dir)) {
            $files = scandir($dir);
            $files = array_filter($files, function ($item) {
                return !is_dir($item) && preg_match('/^.*(?<!-done\.csv)$/', $item, $matches, PREG_OFFSET_CAPTURE);
            });
        }

        if (empty($files)) {
            return false;
        }

        $result = $this->radialRepository->findBy([], ['id' => 'DESC'], 1);
        $maxId = $result[0]->getId();

        $files = array_merge($files);
        $file = $files[0];

        $command = $this->getApplication()->find('shufler:import-data');
        $arguments = [
            'command' => 'shufler:import-data',
            'filename' => sprintf('radial/%s', $file),
            'entity' => 'Radial',
        ];

        $greetInput = new ArrayInput($arguments);
        $returnCode = $command->run($greetInput, $output);
        if ($returnCode !== Command::SUCCESS) {
            $output->writeln('<error>Handle File a échoué</error>');
            return false;
        }

        $filePath = sprintf('%s/%s', $dir, $file);
        $infos = pathinfo($filePath);

        $newName = sprintf(
            '%s/%s-done.%s',
            $dir,
            $infos['filename'],
            $infos['extension']
        );

        $this->filesystem->rename($filePath, $newName, true);
        $output->writeln(sprintf('%s a été importé', $file));

        return $maxId;
    }

    public function matchNewFiles(int $id): void
    {
        $tracks = $this->radialRepository->createQueryBuilder('r')
            ->andWhere('r.id > :id')
            ->setParameter('id', $id)
            ->getQuery()->getResult();

        foreach ($tracks as $track) {
            if ($track->getYoutubeKey() == '') {
                continue;
            }
            if ($matchTrack = $this->entityManager->getRepository(Track::class)
                ->findOneBy(['titre' => $track->getName(), 'auteur' => $track->getAuthor()]
                )) {
                if ($matchTrack->getYoutubeKey()) {
                    $track->setYoutubeKey($matchTrack->getYoutubeKey());
                    $this->entityManager->flush();
                }
            } elseif ($matchTrack = $this->radialRepository->findOneBy(['titre' => $track->getName(), 'auteur' => $track->getAuthor()]
                )) {
                if ($matchTrack->getYoutubeKey()) {
                    $track->setYoutubeKey($matchTrack->getYoutubeKey());
                    $this->entityManager->flush();
                }
            }
        }
    }
}
