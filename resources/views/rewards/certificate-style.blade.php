{{-- The certificate's look, shared by the page and the admin's live preview. --}}
@font-face{font-family:'Playfair Display';src:url('{{ asset('assets/fonts/playfair-display-400.woff2') }}') format('woff2');font-weight:400}
@font-face{font-family:'Playfair Display';src:url('{{ asset('assets/fonts/playfair-display-700.woff2') }}') format('woff2');font-weight:700}
@font-face{font-family:'Inter';src:url('{{ asset('assets/fonts/inter-400.woff') }}') format('woff');font-weight:400}
@page { size: A4 landscape; margin: 0; }
:root { --ink: #3B2A22; --red: #8E3B2F; --gold: #C9962E; --paper: #FBF5E9; }
* { box-sizing: border-box; }
body { margin: 0; background: #E9E1D4; font-family: Inter, system-ui, sans-serif; color: var(--ink); }
.bar { display: flex; flex-wrap: wrap; gap: 8px; justify-content: center; align-items: center; padding: 14px; }
.bar a, .bar button { font: 700 .875rem Inter, sans-serif; padding: 10px 18px; border-radius: 999px; border: 1.5px solid var(--red); background: #fff; color: var(--red); text-decoration: none; cursor: pointer; }
.bar button { background: var(--red); color: #fff; }
.bar .note { width: 100%; text-align: center; font-size: .75rem; color: #6B5A4E; margin: 0; }
.wrap { padding: 0 12px 24px; display: flex; justify-content: center; }
/* A4 landscape is 297 x 210: the sheet keeps that shape at any width. */
.sheet { width: min(100%, 1060px); aspect-ratio: 297 / 210; background: var(--paper); position: relative; box-shadow: 0 10px 30px rgba(59, 42, 34, .18); container-type: inline-size; }
.frame { position: absolute; inset: 3.2cqw; border: .35cqw solid var(--gold); }
.frame::after { content: ""; position: absolute; inset: .9cqw; border: .12cqw solid var(--red); }
.corner { position: absolute; width: 6cqw; height: 6cqw; border: .35cqw solid var(--gold); border-radius: 50%; background: var(--paper); }
.corner.tl { top: 1.6cqw; left: 1.6cqw; } .corner.tr { top: 1.6cqw; right: 1.6cqw; }
.corner.bl { bottom: 1.6cqw; left: 1.6cqw; } .corner.br { bottom: 1.6cqw; right: 1.6cqw; }
.corner::after { content: "\271D"; position: absolute; inset: 0; display: grid; place-items: center; color: var(--red); font-size: 2.6cqw; }
.inner { position: absolute; inset: 6cqw 9cqw 16.5cqw; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; }
.logo { width: 5.5cqw; height: 5.5cqw; margin-bottom: .8cqw; }
.heading { font-family: 'Playfair Display', Georgia, serif; font-weight: 700; font-size: 4.4cqw; color: var(--red); margin: 0; letter-spacing: .02em; }
.rule { width: 22cqw; height: .2cqw; background: var(--gold); margin: 1.4cqw auto; }
.intro { font-size: 1.5cqw; margin: 0; color: #6B5A4E; }
.name { font-family: 'Playfair Display', Georgia, serif; font-size: 5.2cqw; margin: .6cqw 0 .4cqw; color: var(--ink); line-height: 1.1; border-bottom: .15cqw solid rgba(201, 150, 46, .6); padding: 0 3cqw .6cqw; }
.body { font-size: 1.6cqw; line-height: 1.55; max-width: 62cqw; margin: 1.2cqw 0 0; }
.verse { font-family: 'Playfair Display', Georgia, serif; font-style: italic; font-size: 1.45cqw; color: #6B5A4E; max-width: 58cqw; margin: 1.6cqw 0 0; }
.verse b { display: block; font-style: normal; font-family: Inter, sans-serif; font-size: 1.1cqw; color: var(--red); margin-top: .4cqw; }
.foot { position: absolute; left: 9cqw; right: 9cqw; bottom: 7.4cqw; display: flex; justify-content: space-between; align-items: flex-end; font-size: 1.1cqw; }
.sign { text-align: center; min-width: 22cqw; }
.sign .line { border-top: .12cqw solid var(--ink); padding-top: .5cqw; font-weight: 700; }
.sign small { display: block; font-size: .95cqw; color: #6B5A4E; font-weight: 400; }
.seal { width: 9cqw; height: 9cqw; border-radius: 50%; border: .3cqw dashed var(--red); display: grid; place-items: center; color: var(--red); font: 700 1cqw Inter, sans-serif; text-align: center; transform: rotate(-8deg); line-height: 1.3; }
.meta { text-align: center; min-width: 22cqw; }
.meta .line { border-top: .12cqw solid var(--ink); padding-top: .5cqw; font-weight: 700; }
.meta small { display: block; font-size: .95cqw; color: #6B5A4E; }
.cert-no { position: absolute; bottom: 5cqw; left: 0; right: 0; text-align: center; font-size: .85cqw; color: #8A7A6E; }
.preview { position: absolute; top: 4.6cqw; right: 9cqw; font: 700 1cqw Inter, sans-serif; color: #fff; background: var(--red); padding: .3cqw .9cqw; border-radius: 99px; }
@media print {
  body { background: none; }
  .bar { display: none; }
  .wrap { padding: 0; }
  .sheet { width: 297mm; box-shadow: none; }
  .preview { display: none; }
}
body.is-embed { background: transparent; }
body.is-embed .wrap { padding: 0; }
body.is-embed .sheet { width: 100%; box-shadow: none; }
