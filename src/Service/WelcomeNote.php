<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Note;
use App\Entity\NoteRevision;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

class WelcomeNote
{
    private const string FALLBACK_LOCALE = 'en';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TranslatorInterface $translator,
        private readonly Environment $twig,
        private readonly AttachmentStore $attachments,
        private readonly UrlGeneratorInterface $urlGenerator,
        #[Autowire('%kernel.project_dir%/resources/notes/example.png')]
        private readonly string $exampleImage,
    ) {}

    public function createFor(User $user): Note
    {
        $image = $this->attachments->storeContent($user, null, (string) file_get_contents($this->exampleImage), 'example.png', 'image/png');

        $welcome = $this->create($user, 'welcome_note.title', 'welcome', ['name' => $user->getName()]);

        $syntax = $this->create($user, 'welcome_note.syntax_title', 'syntax', [
            'image' => $this->urlGenerator->generate('attachment', ['id' => $image->id]),
        ]);
        $syntax->parent = $welcome;
        $image->note = $syntax;

        return $welcome;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function create(User $user, string $title, string $template, array $context): Note
    {
        $note = new Note();
        $note->user = $user;
        $note->createdBy = $user->getUserIdentifier();
        $note->title = $this->translator->trans($title);
        $note->content = $this->twig->render($this->template($template), $context);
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

    private function template(string $name): string
    {
        $template = \sprintf('notes/%s.%s.md.twig', $name, $this->translator->getLocale());

        return $this->twig->getLoader()->exists($template)
            ? $template
            : \sprintf('notes/%s.%s.md.twig', $name, self::FALLBACK_LOCALE);
    }
}
