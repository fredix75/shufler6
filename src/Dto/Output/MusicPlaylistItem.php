<?php

namespace App\Dto\Output;

use App\Entity\MusicCollection\VTrack;
use Symfony\Component\Validator\Constraints as Assert;

class MusicPlaylistItem
{
    public function __construct(
        #[Assert\Positive]
        public readonly ?int $id,

        public readonly ?string $titre,

        public readonly ?string $auteur,

        public readonly ?string $album,

        public readonly ?string $genre,

        public readonly ?string $picture,

        #[Assert\Positive]
        public readonly ?int $annee,

        #[Assert\Range(min:0, max:5)]
        public readonly ?int $note,

        public readonly ?string $youtubeKey,

        #[Assert\Choice(choices: ['piece', 'radial'])]
        public readonly ?string $dataOrigin
    ) {}

    public static function fromObject(VTrack $track): self
    {
        return new self(
            $track->getIdTrack(),
            $track->getTitle(),
            $track->getAuthor(),
            $track->getAlbumName(),
            $track->getKind(),
            $track->getAlbumPicture(),
            $track->getYear(),
            $track->getNote(),
            $track->getYoutubeKey(),
            $track->getDataOrigin(),
        );
    }
}
