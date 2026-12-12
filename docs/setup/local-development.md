# Local development

## Requirements
PHP 8.3 + Composer, Node 22, Python 3.13, Docker.

## Start the stack
```bash
cp backend/.env.example backend/.env
docker compose up -d postgres redis
cd backend && composer install && php artisan key:generate && php artisan migrate && php artisan serve
```

## Portals (React)
```bash
cd backend && npm ci && npm run dev
```

## Student app (Android, iOS, web)
```bash
npm ci                      # at repo root (workspaces)
cd apps/student
npx expo start              # press w for web, or scan with Expo Go / a development build
```

## AI and media service
```bash
cd services/ai-media && pip install -e ".[dev]" && uvicorn app.main:app --port 8001
```

## Checks before pushing
```bash
cd backend && vendor/bin/pint --test && php artisan test && npm run types && npm run lint:check
cd apps/student && npx tsc --noEmit && npx eslint . && npm test
cd packages/shared && npm run types && npm test
cd services/ai-media && ruff check . && pytest -q
```
