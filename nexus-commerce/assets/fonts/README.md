# Caratteri (Font)

Il tema usa il **system font stack** dichiarato nel token `--nxc-font-stack`
in `style.css` (e duplicato in `assets/css/admin-options.css`): nessuna
richiesta di rete, nessun 404, zero layout shift.

Il vecchio `@font-face 'Nexa'` è stato rimosso perché il file
`fonts/nexa.woff2` non era mai presente nel tema (ogni pagina generava
una richiesta 404) e l'URL puntava comunque a `fonts/` invece di
`assets/fonts/`.

## Ri-aggiungere un font personalizzato

1. Carica il file in questa directory, ad esempio `nexa.woff2`
   (consigliato anche `nexa.woff` / `nexa.ttf` come fallback).
2. In `style.css` (dopo il blocco `:root`) dichiara:

   ```css
   @font-face {
       font-family: 'Nexa';
       src: url('assets/fonts/nexa.woff2') format('woff2');
       font-weight: normal;
       font-style: normal;
       font-display: swap;
   }
   ```

   NB: l'URL è relativo a `style.css` (root del tema), quindi va
   prefissato `assets/fonts/`, non `fonts/`.
3. Usa il font nel body aggiornando il token:

   ```css
   body {
       font-family: 'Nexa', var(--nxc-font-stack);
   }
   ```

4. Se il font va anche nelle pagine admin, ripeti gli stessi passi in
   `assets/css/admin-options.css` (URL relativo a quel file: `../fonts/nexa.woff2`).