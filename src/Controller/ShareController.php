<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Attachment;
use App\Entity\Share;
use App\Service\AttachmentStore;
use App\Service\NotePage;
use App\Service\NoteSharing;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\String\Slugger\SluggerInterface;

final class ShareController extends AbstractController
{
    private const string TOKEN = '[A-Za-z0-9_-]{43}';

    public function __construct(
        private readonly NoteSharing $sharing,
        private readonly SluggerInterface $slugger,
    ) {}

    #[Route('/s/{token}.{_format}', name: 'share', requirements: ['token' => self::TOKEN, '_format' => 'html|md|pdf'], defaults: ['_format' => 'html'], methods: ['GET'])]
    public function show(
        string $token,
        string $_format,
        Request $request,
        NotePage $page,
        #[Target('share_pdf')]
        RateLimiterFactoryInterface $pdfLimiter,
    ): Response {
        $share = $this->sharing->findActive($token) ?? throw $this->createNotFoundException();

        $response = match ($_format) {
            'md' => $this->markdown($share),
            'pdf' => $this->pdf($share, $request, $pdfLimiter),
            default => $this->page($share, $request, $page),
        };

        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    #[Route('/s/{token}/attachments/{id}', name: 'share_attachment', requirements: ['token' => self::TOKEN, 'id' => '\d+'], methods: ['GET'])]
    public function attachment(string $token, int $id, Request $request, EntityManagerInterface $em, AttachmentStore $store): Response
    {
        $share = $this->sharing->findActive($token) ?? throw $this->createNotFoundException();

        if (!\in_array($id, $this->sharing->printData($share)['attachmentIds'], true)) {
            throw $this->createNotFoundException();
        }

        $attachment = $em->find(Attachment::class, $id) ?? throw $this->createNotFoundException();
        $response = $store->response($attachment, $request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    private function page(Share $share, Request $request, NotePage $page): Response
    {
        $data = $this->sharing->printData($share);

        return $page->render($request, $data, $this->attachmentUrls($share, $data['attachmentIds']), [
            'pdf' => $this->generateUrl('share', ['token' => $share->token, '_format' => 'pdf']),
            'md' => $this->generateUrl('share', ['token' => $share->token, '_format' => 'md']),
        ]);
    }

    private function markdown(Share $share): Response
    {
        $data = $this->sharing->printData($share);
        $urls = $this->attachmentUrls($share, $data['attachmentIds'], UrlGeneratorInterface::ABSOLUTE_URL);
        $content = (string) preg_replace_callback(
            '#(?<![\w/])/attachments/\d+\b#',
            static fn (array $match) => $urls[$match[0]] ?? $match[0],
            $data['content'],
        );

        return new Response($content, Response::HTTP_OK, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => $this->disposition($share, 'md'),
        ]);
    }

    private function pdf(Share $share, Request $request, RateLimiterFactoryInterface $pdfLimiter): Response
    {
        $pdf = $this->sharing->pdf($share, static function () use ($request, $pdfLimiter): void {
            $limit = $pdfLimiter->create($request->getClientIp() ?? 'unknown')->consume();

            if (!$limit->isAccepted()) {
                throw new TooManyRequestsHttpException($limit->getRetryAfter()->getTimestamp() - time());
            }
        });

        return new Response($pdf, Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $this->disposition($share, 'pdf'),
        ]);
    }

    /**
     * @param list<int> $ids
     *
     * @return array<string, string>
     */
    private function attachmentUrls(Share $share, array $ids, int $type = UrlGeneratorInterface::ABSOLUTE_PATH): array
    {
        $urls = [];

        foreach ($ids as $id) {
            $urls[$this->generateUrl('attachment', ['id' => $id])] = $this->generateUrl('share_attachment', ['token' => $share->token, 'id' => $id], $type);
        }

        return $urls;
    }

    private function disposition(Share $share, string $extension): string
    {
        $name = ($this->slugger->slug($share->note->title)->lower()->toString() ?: 'note').'.'.$extension;

        return HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, $name);
    }
}
