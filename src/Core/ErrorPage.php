<?php

declare(strict_types=1);

namespace Pediacare\Core;

/**
 * Spec 003 §3: shows short plain-text 4xx answers (not found, no permission, expired form)
 * as a styled page with a way back, instead of a bare line of text.
 */
final class ErrorPage
{
    private const TITLES = [
        400 => 'Check the page address',
        403 => 'You can’t open this page',
        404 => 'Page not found',
        405 => 'This page can’t be opened directly',
        409 => 'Check the details',
        422 => 'Check the details',
    ];

    /** Router answers rewritten in plain words; other messages from controllers are kept. */
    private const MESSAGES = [
        'Page not found.' => 'The address may be mistyped, or the page may have moved.',
        'Method not allowed.' => 'This address belongs to a form button. Open the page first, then use the button.',
    ];

    public static function wrap(Response $response, View $view): Response
    {
        $type = '';
        foreach ($response->headers as $name => $value) {
            if (strtolower($name) === 'content-type') {
                $type = strtolower($value);
            }
        }
        $isShortText = str_starts_with($type, 'text/plain')
            || (str_starts_with($type, 'text/html') && !str_contains($response->body, '<'));
        if ($response->status < 400 || $response->status > 499 || !$isShortText || trim($response->body) === '') {
            return $response;
        }

        $headers = $response->headers;
        foreach (array_keys($headers) as $name) {
            if (strtolower($name) === 'content-type') {
                unset($headers[$name]);
            }
        }
        $headers['Content-Type'] = 'text/html; charset=UTF-8';
        $title = self::TITLES[$response->status] ?? 'Something needs your attention';
        $body = $view->render('errors/page', [
            'title' => $title, 'message' => self::MESSAGES[trim($response->body)] ?? trim($response->body), 'status' => $response->status,
        ], null);

        return new Response($body, $response->status, $headers);
    }
}
