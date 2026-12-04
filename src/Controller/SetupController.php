<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\UserRepository;
use App\Translation\FrontendTranslations;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class SetupController extends AbstractController
{
    #[Route('/setup', name: 'setup', methods: ['GET'])]
    public function __invoke(Request $request, UserRepository $users, FrontendTranslations $translations): Response
    {
        if ($users->hasAny()) {
            return $this->redirectToRoute('root');
        }

        return $this->render('setup.html.twig', [
            'translations' => $translations->forLocale($request->getLocale()),
        ]);
    }
}
