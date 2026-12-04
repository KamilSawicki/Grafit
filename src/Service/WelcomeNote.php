<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Note;
use App\Entity\NoteRevision;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

class WelcomeNote
{
    private const string FALLBACK_LOCALE = 'en';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TranslatorInterface $translator,
        private readonly Environment $twig,
    ) {}

    public function createFor(User $user): Note
    {
        $note = new Note();
        $note->user = $user;
        $note->createdBy = $user->getUserIdentifier();
        $note->title = $this->translator->trans('welcome_note.title');
        $note->content = $this->twig->render($this->template(), ['name' => $user->getName()]);
        $note->hash = $note->contentHash();
        $this->em->persist($note);

        $revision = new NoteRevision();
        $revision->note = $note;
        $revision->createdBy = $note->createdBy;
        $revision->content = $note->content;
        $revision->css = $note->css;
        $this->em->persist($revision);

        return $note;
    }

    private function template(): string
    {
        $template = \sprintf('notes/welcome.%s.md.twig', $this->translator->getLocale());

        return $this->twig->getLoader()->exists($template)
            ? $template
            : \sprintf('notes/welcome.%s.md.twig', self::FALLBACK_LOCALE);
    }
}
