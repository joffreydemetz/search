<?php

declare(strict_types=1);

namespace JDZ\Search;

/**
 * The excerpt of a result: the paragraphs of its content that match the
 * search terms, each cut to a window of words around its first match, every
 * match of the window in a <strong>.
 *
 * @author Joffrey Demetz <joffrey.demetz@gmail.com>
 */
final class Isolator
{
    /** the elements kept in a content: the others are stripped, their text kept */
    private const array BLOCKS = [
        'div', 'blockquote', 'figure', 'figcaption', 'p', 'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
    ];

    private int $numWordsAround = 10;
    /** the terms alternation, quoted for a regex; '' without a usable term */
    private string $regex = '';
    private string $content = '';

    /**
     * The number of words kept on each side of a paragraph's first match
     * (default 10): before it, fewer when a sentence break comes near the edge
     * of the window; after it, the word of the match plus that many.
     */
    public function setNumWordsAround(int $numWordsAround): static
    {
        $this->numWordsAround = $numWordsAround;
        return $this;
    }

    /**
     * Sets the terms to highlight. Empty terms and terms that are not valid
     * UTF-8 are dropped; the others match as literal text (their regex
     * characters quoted), case-insensitively.
     *
     * @param string ...$terms  e.g. the words of a search; none clears them
     */
    public function setTerms(string ...$terms): static
    {
        $terms = array_filter($terms, fn(string $term) => '' !== $term && mb_check_encoding($term, 'UTF-8'));

        $this->regex = implode('|', array_map(fn(string $term) => preg_quote($term, '/'), $terms));

        return $this;
    }

    /**
     * Whether a usable term remains (not empty, valid UTF-8).
     */
    public function hasTerms(): bool
    {
        return '' !== $this->regex;
    }

    /**
     * Sets the HTML to excerpt, cleaned: bytes that are not valid UTF-8 become
     * '?' (mb_scrub), a curly apostrophe becomes a straight one, &nbsp; a space,
     * runs of white space one space; style and class attributes are removed and
     * every tag but div, blockquote, figure, figcaption, p, ul, ol, li and
     * h1-h6 is stripped (its text kept).
     */
    public function setContent(string $content): static
    {
        $this->content = $this->cleanContent($content);
        return $this;
    }

    /**
     * The cleaned content after setContent(), the excerpt after highlight().
     */
    public function getContent(): string
    {
        return $this->content;
    }

    /**
     * Replaces the content with its excerpt, one <p> of HTML.
     *
     * Every text node of the content is a paragraph. Each paragraph that
     * matches a term gives an excerpt around its first match (see
     * setNumWordsAround()), escaped, every match of the excerpt in a <strong>
     * and &hellip; where the paragraph was cut; the excerpts are joined by a
     * space. When no paragraph matches, or no usable term is set, the result
     * is the start of the content: its first numWordsAround x 2 words, escaped,
     * the paragraphs joined by ' [...] ', &hellip; at the end when it was cut.
     * Runs of white space become one space. Call setContent() again before
     * the next highlight().
     */
    public function highlight(): static
    {
        $paragraphs = [];

        // the HTML of a content is rarely valid: collect libxml's errors, then drop them and restore the mode
        $internalErrors = libxml_use_internal_errors(true);

        $root = new \DOMDocument('1.0', 'utf-8');
        $root->preserveWhiteSpace = false;
        // libxml reads HTML without a charset as Latin-1: hand it ASCII, the rest as numeric entities
        $html = mb_encode_numericentity($this->content, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8');
        $root->loadHtml('<html>' . $html . '</html>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($internalErrors);

        $box = $root->getElementsByTagName('html');
        if ($box->length) {
            foreach ($box as $item) {
                foreach ($item->childNodes as $element) {
                    $this->extractParagraphs($element, $paragraphs);
                }
            }
        }

        $found = [];

        if ($this->hasTerms()) {
            foreach ($paragraphs as $p) {
                if (null !== ($excerpt = $this->excerpt($p))) {
                    $found[] = $excerpt;
                }
            }
        }

        if ($found) {
            $this->content = '<p>' . implode(' ', $found) . '</p>';
        } else {
            $this->content = '<p>' . $this->beginning($paragraphs) . '</p>';
        }

        // /u: \s is Unicode white space, as it was with mb_ereg_replace() (deprecated on PHP 8.6)
        $this->content = preg_replace('/\s\s+/u', ' ', $this->content) ?? $this->content;
        $this->content = str_replace('&hellip; &hellip;', '&hellip;', $this->content);

        return $this;
    }

    /**
     * The excerpt of a paragraph: numWordsAround words before its first match
     * (fewer after a sentence break near the window's edge) and after it, every
     * match in the window highlighted; null when nothing matches.
     *
     * The pattern used to be a greedy (.*)(term)(.*): only the last match was
     * highlighted and whatever followed it was always cut.
     */
    private function excerpt(string $paragraph): ?string
    {
        $pattern = '/(' . $this->regex . ')/isu';

        if (1 !== preg_match($pattern, $paragraph, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $before = substr($paragraph, 0, $m[0][1]);
        $rest = substr($paragraph, $m[0][1]);

        // the words before: the last one is '' when the match starts a word, else
        // the start of the word the match is in, glued to the highlight
        $words = [];
        $cutBefore = false;

        if ('' !== $before) {
            $beforeWords = explode(' ', $before);
            $w = 0;
            $cbw = count($beforeWords);

            for ($i = $cbw - 1; $i >= 0 && $w <= $this->numWordsAround; $i--) {
                if ($w > ($this->numWordsAround - 4) && 1 === preg_match("/[\):,;\.]+/", $beforeWords[$i])) {
                    break;
                }

                array_unshift($words, $beforeWords[$i]);
                $w++;
            }

            $cutBefore = $cbw > $w;
        }

        // the match and the words after it
        $afterWords = explode(' ', $rest);
        $cutAfter = count($afterWords) > $this->numWordsAround + 1;
        $afterWords = array_slice($afterWords, 0, $this->numWordsAround + 1);

        $excerpt = $this->mark(implode(' ', $words) . implode(' ', $afterWords), $pattern);

        if ($cutBefore) {
            $excerpt = '&hellip; ' . $excerpt;
        }

        if ($cutAfter) {
            $excerpt .= ' &hellip;';
        }

        return $excerpt;
    }

    /**
     * The first numWordsAround x 2 words of the paragraphs, for a content the
     * highlight finds nothing in: a row found through another column, or by an
     * accent-insensitive collation.
     *
     * @param list<string> $paragraphs
     */
    private function beginning(array $paragraphs): string
    {
        $left = $this->numWordsAround * 2;
        $kept = [];
        $cut = false;

        foreach ($paragraphs as $paragraph) {
            if ($left <= 0) {
                $cut = true;
                break;
            }

            // the white space around the words stays, as in the content
            $words = preg_split('/(?<=\S)(?=\s+\S)/u', $paragraph) ?: [$paragraph];
            $cut = count($words) > $left;
            $kept[] = $this->escape(implode('', array_slice($words, 0, $left)));
            $left -= count($words);
        }

        $text = implode(' [...] ', $kept);

        if ($cut) {
            $text .= ($kept ? ' ' : '') . '&hellip;';
        }

        return $text;
    }

    /**
     * The text escaped, every match of the pattern in a <strong>.
     */
    private function mark(string $text, string $pattern): string
    {
        $pieces = preg_split($pattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $marked = '';

        foreach ($pieces as $i => $piece) {
            $marked .= 1 === $i % 2 ? '<strong>' . $this->escape($piece) . '</strong>' : $this->escape($piece);
        }

        return $marked;
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Adds the text nodes of the node to the paragraphs, going through the
     * elements that cleanContent() keeps.
     *
     * @param list<string> $paragraphs
     */
    private function extractParagraphs(\DOMNode $node, array &$paragraphs): void
    {
        if ($node instanceof \DOMText) {
            if ('' !== trim($node->data, " \n\r\t\v\0\f")) {
                $paragraphs[] = $node->data;
            }

            return;
        }

        if ($node instanceof \DOMElement && in_array($node->nodeName, self::BLOCKS, true)) {
            foreach ($node->childNodes as $child) {
                $this->extractParagraphs($child, $paragraphs);
            }
        }
    }

    private function cleanContent(string $content): string
    {
        // content that is not valid UTF-8 (a Latin-1 column, a cut sequence): each bad byte becomes ?
        $content = mb_scrub($content, 'UTF-8');
        // a curly apostrophe reads as the straight one of the search term (the replace used to be a no-op)
        $content = str_replace("\u{2019}", "'", $content);
        $content = str_replace("œ", "&oelig;", $content);
        $content = str_replace("&nbsp;", " ", $content);
        $content = (string) preg_replace('/\s\s+/u', ' ', $content);
        $content = (string) preg_replace('/ style="[^"]+"/', '', $content);
        $content = (string) preg_replace('/ class="[^"]+"/', '', $content);
        // the form feed too, on every PHP version (8.6 added it to trim()'s default list)
        $content = trim($content, " \n\r\t\v\0\f");
        $content = strip_tags($content, self::BLOCKS);

        return $content;
    }
}
