<?php

declare(strict_types=1);

namespace App\Module\AiAssistant\Capability\Web;

final class LandingPage
{
    public static function render(array $step, string $domain): string
    {
        $title = htmlspecialchars($step['title'] ?: 'Yakında', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $description = htmlspecialchars($step['text'] ?: 'Sitemizi hazırlıyoruz.', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $host = htmlspecialchars($domain, ENT_QUOTES, 'UTF-8');
        if ($step['type'] === 'art') {
            return <<<HTML
                <!doctype html><html lang="tr"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
                <title>$title · $host</title>
                <style>
                *{box-sizing:border-box}body{margin:0;color:#211c29;background:#f8f3e9;font:16px system-ui}
                main{min-height:100svh;display:grid;grid-template-columns:1fr 1fr;align-items:center;gap:3vw;padding:5vw}
                article{min-width:0;overflow-wrap:anywhere}small{display:block;border-top:1px solid;padding-top:1em;letter-spacing:.12em}
                h1{font:italic 500 clamp(3rem,10vw,11rem)/.88 Georgia,serif;letter-spacing:-.065em;margin:.6em 0}
                p{white-space:pre-wrap;line-height:1.6}svg{width:100%;max-height:88svh}
                @media(prefers-reduced-motion:no-preference){g{transform-origin:360px 165px;animation:spin 36s linear infinite}@keyframes spin{to{transform:rotate(360deg)}}}
                @media(max-width:680px){main{grid-template-columns:1fr;padding:8vw;gap:2em}svg{max-height:48svh}h1{font-size:15vw}}
                </style><main><article><small>$host</small><h1>$title</h1><p>$description</p></article>
                <svg viewBox="0 0 520 610" aria-hidden="true">
                <defs><linearGradient id="sun" x2="0" y2="1"><stop stop-color="#ffaf55"/><stop offset="1" stop-color="#fe4038"/></linearGradient>
                <pattern id="lines" width="9" height="9" patternUnits="userSpaceOnUse"><path d="M0 0H9" stroke="#201a32" stroke-width="3"/></pattern></defs>
                <rect width="520" height="610" fill="#ddd6fc"/><circle cx="206" cy="233" r="180" fill="url(#sun)"/>
                <path fill="#3534b8" d="M0 610V350Q100 435 246 307T520 288V610Z"/>
                <path fill="#f8f3e9" d="M84 610V442a134 134 0 0 1 268 0V610Z"/>
                <circle cx="340" cy="451" r="154" fill="url(#lines)"/>
                <g stroke="#211c29" stroke-width="10"><path d="M360 60v210M255 165h210M286 91l148 148M286 239 434 91"/></g>
                </svg></main></html>
                HTML;
        }
        return <<<HTML
            <!doctype html><html lang="tr"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
            <title>$title · $host</title>
            <style>body{margin:0;min-height:100svh;display:grid;place-items:center;text-align:center;background:radial-gradient(ellipse at 50% 0,#243f76,#081225 70%);color:#fff;font:18px/1.6 system-ui}main{max-width:42rem;padding:2rem;overflow-wrap:anywhere}small{color:#93c5fd;letter-spacing:.12em}h1{margin:.2em 0;font:700 clamp(3rem,10vw,6rem)/1.1 system-ui;letter-spacing:-.05em}p{color:#cfdef4;white-space:pre-wrap}</style>
            <main><small>$host</small><h1>$title</h1><p>$description</p></main></html>
            HTML;
    }
}
