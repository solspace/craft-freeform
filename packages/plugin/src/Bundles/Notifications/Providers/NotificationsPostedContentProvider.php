<?php

namespace Solspace\Freeform\Bundles\Notifications\Providers;

use Solspace\Freeform\Bundles\Notifications\Parsers\HtmlTemplateParser;

class NotificationsPostedContentProvider
{
    private const CONVERSION_MAP = [
        'bodyHtml' => 'body',
        'bodyText' => 'text',
        'subject',
        'fromName',
        'fromEmail',
        'replyToName',
        'replyToEmail',
        'cc',
        'bcc',
    ];

    private const NO_HTML_FIELDS = [
        'subject',
        'fromName',
        'fromEmail',
        'replyToName',
        'replyToEmail',
        'cc',
        'bcc',
    ];

    public function __construct(private HtmlTemplateParser $htmlTemplateParser) {}

    public function getConvertedPostWithTwigValues(): array
    {
        $post = \Craft::$app->request->post();
        foreach (self::CONVERSION_MAP as $convertable => $field) {
            $key = \is_int($convertable) ? $field : $convertable;
            $post[$key] = $this->convertField($field, $post[$field] ?? '');
        }

        return $post;
    }

    public function convertField(string $field, string $source): string
    {
        $source = trim(str_replace('&nbsp;', ' ', $this->htmlTemplateParser->toTwig($source)));

        return \in_array($field, self::NO_HTML_FIELDS, true) ? strip_tags($source) : $source;
    }
}
