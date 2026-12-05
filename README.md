# DEVELOPER X CT REPORTER BOT — Vercel PHP

This project uses Vercel's Docker/Container deployment with FrankenPHP.
It is not a plain PHP upload. Keep `Dockerfile` and `Caddyfile` at the repository root.

## Files
- `public/index.php` — Telegram webhook handler
- `Dockerfile` — PHP 8.4 + FrankenPHP container
- `Caddyfile` — HTTP server configuration

## Vercel deployment
1. Upload all files/folders in this ZIP to a GitHub repository.
2. In Vercel, import that repository as a new project.
3. In Project Settings / Build & Development Settings, ensure Framework Preset is **Other** or **Container** (if shown). Vercel should detect the root Dockerfile and use the Container preset.
4. Add these Environment Variables for Production (and Preview only if needed):
   - `BOT_TOKEN` = a NEW token from @BotFather (revoke the token exposed in chat first)
   - `OWNER_ID` = your own numeric Telegram user ID
   - `APP_URL` = your deployed Vercel URL, e.g. `https://your-project.vercel.app` (no trailing slash)
   - `WEBHOOK_SECRET` = 32+ random letters/numbers/underscore/hyphen
   - `SETUP_KEY` = a different long random secret
5. Deploy / redeploy.
6. Open `https://YOUR-APP.vercel.app/health` and confirm `{"status":"ok",...}`.
7. Open once: `https://YOUR-APP.vercel.app/setup?key=YOUR_SETUP_KEY`
   A successful Telegram response contains `"ok":true`.
8. Open the Telegram bot and send `/start`, then `/admin` as the owner.

## Bot commands
- `/start` — welcome message
- `/help` — help
- `/report details and public evidence link` — forwards a report to OWNER_ID
- `/admin` — owner-only information

This is a report intake/review assistant. It does not mass-report channels or automatically ban Telegram channels. Telegram makes enforcement decisions.

## Important storage limitation
This starter does not store user/report history locally. Vercel container files are not durable or shared between instances. Add an external database (Postgres/Redis) before adding persistent user lists, bans, report history, or broadcast queues.

## Security
- Never commit the bot token or secrets to GitHub.
- The old token disclosed in chat should be revoked at @BotFather.
- Do not share `SETUP_KEY` or `WEBHOOK_SECRET`.
