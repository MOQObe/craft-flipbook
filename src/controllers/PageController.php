<?php

namespace moqo\flipbook\controllers;

use craft\web\Controller;
use moqo\flipbook\helpers\Bots;
use yii\web\ForbiddenHttpException;
use yii\web\Response;

/** Renders a flipbook's own URL: never indexable, never served to AI crawlers. */
class PageController extends Controller
{
    protected array|int|bool $allowAnonymous = ['show'];

    public function actionShow(string $template, array $variables = []): Response
    {
        if (Bots::isAi($this->request->getUserAgent())) {
            throw new ForbiddenHttpException();
        }
        $response = $this->renderTemplate($template, $variables);
        $response->getHeaders()->set('X-Robots-Tag', Bots::ROBOTS_TAG);

        return $response;
    }
}
