<?php

/**
 * The docs, from the files people already read on GitHub: the "## " sections of README.md are pages, and so are the
 * files of docs/. One text to keep right; the site only frames it (helpers.php draws the code blocks, the tables, the
 * notes and the screenshots).
 *
 * A picture written as ![alt](docs/img/shots/<name>-1080.webp) — img/shots/… inside docs/ — becomes shot('<name>', alt):
 * framed, with its sizes.
 */

declare(strict_types=1);

// Inside a function: build.php requires this file in its own scope, and its variables must not meet these.
return (static function (): array {

    /** README section (or file) → [address, title, lead]. Add a page here and in nav_sections() of helpers.php. */
    $map = [
        'What you get' => ['/docs/', 'Overview', 'Everything Checkin does, and where each part is explained.'],
        'Architecture' => ['/docs/how-it-works/', 'How it works', 'Fortify in front, Passport and a thin OpenID Connect layer behind, one interface for people and administrators.'],
        'Requirements' => ['/docs/requirements/', 'Requirements', null],
        'Local setup' => ['/docs/installation/', 'Installation', 'From an empty folder to the first passkey.'],
        'Registering an application' => ['/docs/applications/', 'Registering an application', 'A client id and a secret: then the application signs people in with Checkin.'],
        'file:docs/integration.md' => ['/docs/integration/', 'Connecting applications', 'The products of the family, other Laravel applications, and any OpenID Connect client.'],
        'file:docs/examples.md' => ['/docs/examples/', 'Examples', 'Boogle, Studio, Hub, Grafana and the others, connected step by step: the command, the lines of <code>.env</code>, the roles.'],
        'Who can sign in where' => ['/docs/access/', 'Who can sign in where', 'Open to everyone or to the people assigned, trusted or with a consent screen.'],
        'Roles' => ['/docs/roles/', 'Roles', 'Who is what in each application: set on Checkin, sent in the tokens, mapped by the application.'],
        'file:docs/security.md' => ['/docs/security/', 'Security', 'Passkeys and second factors, brute-force locks, security emails, and what single sign-on guarantees.'],
        'file:docs/social-login.md' => ['/docs/social-login/', 'Google, GitHub and Microsoft', 'An optional way in for accounts that already exist — the second factor still applies.'],
        'file:docs/compliance.md' => ['/docs/compliance/', 'Compliance', 'GDPR, NIS2, SOC 2 and ISO/IEC 27001: the controls, the evidence, and what stays with you.'],
        'file:docs/administration.md' => ['/docs/administration/', 'Administration', 'People, applications, roles, the audit log and the locks, day to day.'],
        'file:docs/branding.md' => ['/docs/branding/', 'Branding', 'Your name, your logo, your colours, your typeface and your picture on the sign-in page — the domain it answers at, and the e-mail domains that may have an account.'],
        'Updates' => ['/docs/updates/', 'Updates', 'Checkin keeps itself up to date, with a backup and a way back.'],
        'Artisan commands' => ['/docs/commands/', 'Artisan commands', null],
        'OpenID Connect endpoints' => ['/docs/endpoints/', 'OpenID Connect endpoints', 'Discovery, authorization, token, UserInfo, keys and logout, at a glance.'],
        'file:docs/oidc.md' => ['/docs/oidc/', 'OpenID Connect reference', 'The endpoints, the ID token and its claims, scopes and roles, and how to verify a token.'],
        'Configuration' => ['/docs/configuration/', 'Configuration', 'Every setting of <code>.env</code>, in one table.'],
        'Production' => ['/docs/production/', 'Production', null],
        'file:docs/deployment.md' => ['/docs/deployment/', 'Deployment checklist', null],
        'file:docs/architecture.md' => ['/docs/architecture/', 'Design decisions', 'Why OpenID Connect, why Passport, and how a sign-in travels.'],
        'Testing' => ['/docs/testing/', 'Testing', null],
    ];

    $root = dirname(__DIR__, 2);
    $sections = [];
    foreach (array_slice(preg_split('/\n(?=## )/', (string) file_get_contents($root.'/README.md')) ?: [], 1) as $part) {
        [$heading, $body] = array_pad(explode("\n", $part, 2), 2, '');
        $sections[trim(substr($heading, 3))] = trim((string) preg_replace('/\n---\s*$/', '', trim($body)));
    }

    $sources = [];
    foreach ($map as $key => [$path]) {
        if (str_starts_with($key, 'file:')) {
            $sources[$key] = trim((string) preg_replace('/^# .*\n/', '', (string) file_get_contents($root.'/'.substr($key, 5)), 1));
        } elseif (isset($sections[$key])) {
            $sources[$key] = $sections[$key];
        } else {
            fwrite(STDERR, "! README.md has no \"## {$key}\" section\n");
        }
    }

    // Where every heading of the README lives now, so a link between sections becomes a link between pages.
    $anchors = [];
    // The files of docs/, as GitHub links them: docs/oidc.md from the README, oidc.md from beside it.
    $files = [];
    foreach ($map as $key => [$path]) {
        if (str_starts_with($key, 'file:')) {
            $files[substr($key, 5)] = $path;
            $files[basename(substr($key, 5))] = $path;
        }
    }
    foreach ($sources as $key => $markdown) {
        [$path] = $map[$key];
        if (! str_starts_with($key, 'file:')) {
            $anchors[slugify($key)] = $path;
            // GitHub drops "&" and keeps both hyphens around it: #people-roles--permissions.
            $anchors[trim((string) preg_replace('/\s/', '-', (string) preg_replace('/[^a-z0-9 -]/', '', strtolower($key))), '-')] = $path;
        }
        preg_match_all('/^#{2,4} (.+)$/m', $markdown, $titles);
        foreach ($titles[1] as $title) {
            $anchors[slugify($title)] ??= $path.'#'.slugify($title);
        }
    }

    $inline = static function (string $text) use ($anchors, $files): string {
        $kept = [];
        $keep = static function (string $html) use (&$kept): string {
            $kept[] = $html;

            return "\x00".(count($kept) - 1)."\x00";
        };
        $text = (string) preg_replace_callback('/`([^`]+)`/', static fn (array $m): string => $keep('<code>'.e($m[1]).'</code>'), $text);
        $text = (string) preg_replace_callback('/<\/?(?:kbd|br)\b[^>]*>/', static fn (array $m): string => $keep($m[0]), $text);
        $text = e($text);
        $text = (string) preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', static function (array $m) use ($anchors, $files): string {
            $to = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (str_starts_with($to, '#')) {
                $to = $anchors[substr($to, 1)] ?? $anchors[slugify(substr($to, 1))] ?? $to;
            } elseif (isset($files[explode('#', $to)[0]])) {
                [$file, $hash] = array_pad(explode('#', $to, 2), 2, null);
                $to = $files[$file].($hash !== null ? '#'.$hash : '');
            } elseif (preg_match('~^(?:\.\./)?README\.md#(.+)$~', $to, $section) === 1) {
                $to = $anchors[$section[1]] ?? '/docs/';
            } elseif (! preg_match('~^(https?:|mailto:|/)~', $to)) {
                // Another file of the repository (LICENSE, tools/docs-site/README.md): on GitHub.
                $to = REPO.'/blob/main/'.$to;
            } elseif ($to === 'https://checkin.web.ap.it/') {
                $to = '/';
            }

            return '<a href="'.e($to).'">'.$m[1].'</a>';
        }, $text);
        $text = (string) preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $text);
        $text = (string) preg_replace('/(^|[\s(])\*([^*\s][^*]*)\*/', '$1<em>$2</em>', $text);

        return (string) preg_replace_callback('/\x00(\d+)\x00/', static fn (array $m): string => $kept[(int) $m[1]], $text);
    };

    $picture = static function (string $line): ?string {
        if (preg_match('/^!\[([^\]]*)\]\((?:docs\/)?img\/shots\/([a-z0-9-]+?)(?:-1080)?\.webp\)$/', trim($line), $m) === 1) {
            return shot($m[2], $m[1]);
        }
        if (preg_match('/^<img src="(?:docs\/)?img\/shots\/([a-z0-9-]+?)(?:-1080)?\.webp" alt="([^"]*)"/', trim($line), $m) === 1) {
            return shot($m[1], $m[2], ['class' => 'narrow']);
        }

        return null;
    };

    $render = static function (string $markdown) use ($inline, $picture): string {
        $lines = explode("\n", $markdown);
        $count = count($lines);
        $html = [];
        $i = 0;
        $isItem = static fn (string $line): bool => preg_match('/^\s*([-*]|\d+\.) /', $line) === 1;
        $fence = static function () use (&$lines, &$i, $count): string {
            $lang = trim(substr(trim($lines[$i]), 3)) ?: 'text';
            $body = [];
            for ($i++; $i < $count && ! str_starts_with(trim($lines[$i]), '```'); $i++) {
                $body[] = $lines[$i];
            }
            $i++;

            return code(implode("\n", $body), ['env' => 'dotenv', 'sh' => 'bash', 'shell' => 'bash', '' => 'text'][$lang] ?? $lang);
        };
        $list = static function (int $indent) use (&$list, &$lines, &$i, $count, $inline, $isItem, $fence): string {
            $ordered = preg_match('/^\s*\d+\. /', $lines[$i]) === 1;
            $items = [];
            while ($i < $count) {
                if (preg_match('/^(\s*)([-*]|\d+\.) (.*)$/', $lines[$i], $m) !== 1 || strlen($m[1]) < $indent) {
                    break;
                }
                if (strlen($m[1]) > $indent) {
                    $items[count($items) - 1] .= $list(strlen($m[1]));

                    continue;
                }
                $item = $inline($m[3]);
                $i++;
                // What follows an item, indented or after one empty line, belongs to it: more text, a code block.
                while ($i < $count) {
                    $line = $lines[$i];
                    $next = $lines[$i + 1] ?? '';
                    if (str_starts_with(trim($line), '```') && ! $isItem($line)) {
                        $item .= $fence();
                    } elseif (preg_match('/^\s{2,}\S/', $line) === 1 && ! $isItem($line)) {
                        $item .= ' '.$inline(trim($line));
                        $i++;
                    } elseif ($line === '' && (str_starts_with(trim($next), '```') || (preg_match('/^\s{2,}\S/', $next) === 1 && ! $isItem($next)))) {
                        $i++;
                    } else {
                        break;
                    }
                }
                $items[] = $item;
                if (($lines[$i] ?? null) === '' && $isItem($lines[$i + 1] ?? '')) {
                    $i++;
                }
            }
            $tag = $ordered ? 'ol' : 'ul';

            return "<{$tag}>".implode('', array_map(static fn (string $item): string => "<li>{$item}</li>", $items))."</{$tag}>";
        };

        while ($i < $count) {
            $line = $lines[$i];
            if (trim($line) === '' || preg_match('/^---+$/', trim($line)) === 1) {
                $i++;
            } elseif (str_starts_with($line, '```')) {
                $html[] = $fence();
            } elseif (preg_match('/^(#{2,4}) (.+)$/', $line, $m) === 1) {
                // The page title is the h1: "## " and "### " are its sections, "#### " their parts.
                $level = strlen($m[1]) === 4 ? 3 : 2;
                $title = (string) preg_replace('/\[([^\]]+)\]\([^)]+\)/', '$1', $m[2]);
                $html[] = "<h{$level}>".$inline($title)."</h{$level}>";
                $i++;
            } elseif (str_starts_with($line, '|') && preg_match('/^\|[\s:|-]+\|$/', trim($lines[$i + 1] ?? '')) === 1) {
                $cells = static fn (string $row): array => array_map(static fn (string $cell): string => $inline(trim($cell)), preg_split('/(?<!\\\\)\|/', trim(trim($row), '|')) ?: []);
                $head = $cells($line);
                $rows = [];
                for ($i += 2; $i < $count && str_starts_with($lines[$i], '|'); $i++) {
                    $rows[] = $cells($lines[$i]);
                }
                // A table of pictures (the README's gallery) is a row of framed screenshots here.
                $html[] = table($head, $rows);
            } elseif ($isItem($line)) {
                preg_match('/^\s*/', $line, $m);
                $html[] = $list(strlen($m[0]));
            } elseif (str_starts_with($line, '>')) {
                $quote = [];
                for (; $i < $count && str_starts_with($lines[$i], '>'); $i++) {
                    $quote[] = (string) preg_replace('/^> ?/', '', $lines[$i]);
                }
                $html[] = callout('<p>'.$inline(implode(' ', $quote)).'</p>');
            } elseif (($figure = $picture($line)) !== null) {
                $html[] = $figure;
                $i++;
            } else {
                $paragraph = [];
                for (; $i < $count && trim($lines[$i]) !== '' && preg_match('/^(```|#{2,4} |\||>|!\[|\s*([-*]|\d+\.) )/', $lines[$i]) !== 1; $i++) {
                    $paragraph[] = trim($lines[$i]);
                }
                $html[] = '<p>'.$inline(implode(' ', $paragraph)).'</p>';
            }
        }

        return implode("\n", $html);
    };

    $section = [];
    foreach (nav_sections() as $name => $paths) {
        foreach ($paths as $path) {
            $section[$path] = $name;
        }
    }

    $pages = [];
    foreach ($sources as $key => $markdown) {
        [$path, $title, $lead] = $map[$key];
        $html = $render($markdown);
        $plain = trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) preg_replace('/<(div class="code"|figure|table).*?<\/(div>\s*<\/div|figure|table)>/s', ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $description = $lead !== null ? html_entity_decode(strip_tags($lead), ENT_QUOTES | ENT_HTML5, 'UTF-8') : mb_substr($plain, 0, 155).(mb_strlen($plain) > 155 ? '…' : '');
        $pages[] = [
            'path' => $path,
            'title' => $title,
            'description' => $description,
            'lead' => $lead,
            'file' => str_starts_with($key, 'file:') ? substr($key, 5) : 'README.md',
            'og' => ['title' => $title, 'kicker' => 'Docs · '.($section[$path] ?? 'Checkin')],
            'body' => static function () use ($html, $path): void {
                if ($path === '/docs/') {
                    echo cards([
                        ['/docs/installation/', 'Install it', 'PHP 8.6 (8.4 or newer), a database and HTTPS: the first passkey in a few minutes.', 'terminal'],
                        ['/docs/integration/', 'Connect an application', 'The products of the family in four fields; any other with OpenID Connect.', 'link'],
                        ['/docs/examples/', 'Copy an example', 'Boogle, Studio, Hub, a Filament panel, Grafana: the command, the lines, the roles.', 'code'],
                        ['/docs/roles/', 'Give out roles', 'Per application and per person, sent in the tokens, mapped by the application.', 'users'],
                        ['/docs/security/', 'Keep it safe', 'Passkeys, second factors, brute-force locks, emails and the audit log.', 'shield'],
                    ]);
                }
                echo $html;
            },
        ];
    }

    return $pages;

})();
