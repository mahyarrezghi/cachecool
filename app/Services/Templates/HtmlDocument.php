<?php

namespace App\Services\Templates;

use DOMDocument;
use DOMNode;
use DOMXPath;

class HtmlDocument
{
    public static function load(string $html): DOMDocument
    {
        $dom = new DOMDocument('1.0', 'UTF-8');

        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        foreach (iterator_to_array($dom->childNodes) as $node) {
            if ($node->nodeType === XML_PI_NODE) {
                $dom->removeChild($node);
            }
        }

        return $dom;
    }

    public static function xpath(DOMDocument $dom): DOMXPath
    {
        return new DOMXPath($dom);
    }

    public static function body(DOMDocument $dom): ?DOMNode
    {
        $body = $dom->getElementsByTagName('body')->item(0);

        return $body ?? $dom->documentElement;
    }

    public static function pathOf(DOMNode $node): string
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            $parentPath = self::pathOf($node->parentNode);
            $index = 0;

            foreach ($node->parentNode->childNodes as $sibling) {
                if ($sibling->nodeType === XML_TEXT_NODE) {
                    $index++;

                    if ($sibling->isSameNode($node)) {
                        break;
                    }
                }
            }

            return $parentPath.'/text()['.$index.']';
        }

        if ($node->nodeType !== XML_ELEMENT_NODE) {
            return '';
        }

        $tag = strtolower($node->nodeName);
        $parent = $node->parentNode;

        if (! $parent instanceof \DOMElement) {
            return '/'.$tag;
        }

        $index = 0;

        foreach ($parent->childNodes as $sibling) {
            if ($sibling->nodeType === XML_ELEMENT_NODE && strtolower($sibling->nodeName) === $tag) {
                $index++;

                if ($sibling->isSameNode($node)) {
                    break;
                }
            }
        }

        return self::pathOf($parent).'/'.$tag.'['.$index.']';
    }

    public static function textOf(DOMNode $node, int $limit = 90): string
    {
        $text = preg_replace('/\s+/u', ' ', (string) $node->textContent) ?? '';

        return mb_strlen($text) > $limit ? mb_substr($text, 0, $limit).'…' : $text;
    }
}
