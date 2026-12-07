<?php

namespace App\Controller;

use App\Service\AppVersion;
use App\Translation\FrontendTranslations;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class AppController extends AbstractController
{
    #[Route('/app/{path}', name: 'app', requirements: ['path' => '.*'], defaults: ['path' => ''], methods: ['GET'], priority: -100)]
    public function __invoke(Request $request, FrontendTranslations $translations, AppVersion $version): Response
    {
        return $this->render('app.html.twig', [
            'translations' => $translations->forLocale($request->getLocale()),
            'version' => $version->toArray(),
        ]);
    }
}
