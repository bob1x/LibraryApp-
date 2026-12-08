# ISET Library — Symfony 7 library management app

Roles: **Library agent** (staff) and **Student**. Includes six AI agents.

## Quick start
Requirements: PHP 8.3+, Composer, the Symfony CLI (optional), SQLite extension (default DB).

```bash
./setup.sh          # creates the Symfony project in ./library, installs bundles, copies this code, builds DB, loads demo data
cd library
nano .env.local     # set your AI backend (see below)
symfony serve       # or: php -S localhost:8000 -t public
```
Windows: run the commands from `setup.sh` one by one in PowerShell (`copy` the folders `config src templates public` into the project).

Demo logins: `agent@library.test / agent123` · `student@library.test / student123`

## AI backend
One OpenAI-compatible client (`src/Service/Ai/LlmClient.php`) works with both:
- **OpenRouter**: `AI_BASE_URL=https://openrouter.ai/api/v1`, `AI_API_KEY=sk-or-…`, `AI_MODEL=openai/gpt-4o-mini` (any model id from openrouter.ai/models)
- **Ollama**: `AI_BASE_URL=http://localhost:11434/v1`, `AI_API_KEY=ollama`, `AI_MODEL=llama3.1` (run `ollama pull llama3.1`)

To use `symfony/ai-bundle` instead, re-implement `LlmClient::chat()` with the bundle's Platform/Agent; the agents only depend on `chat()` and `json()`.

## Business rules
- One copy per title: `available → reserved → borrowed → available`.
- Students reserve; the hold lasts 24 h. Expired holds are released lazily on page loads **and** by `php bin/console app:reservations:expire` (add to cron: `*/5 * * * * cd /path && php bin/console app:reservations:expire`).
- Agents can only lend against an active reservation. Loan = 14 days. Max 3 active reservations per student.

## The six agents (page `/ai`)
| Agent | Who | How it works |
|---|---|---|
| Find a book | all | keyword retrieval over catalogue → LLM picks & justifies |
| Ask the library | all | rules + relevant books + the reader's own loans → LLM answer |
| Catalogue analysis | agent | SQL statistics → LLM answers in natural language |
| Acquisitions | agent | loans vs. coverage per category → prioritised proposals |
| Record check | agent | rule checks (ISBN checksum, missing data, duplicates) → LLM drafts fixes |
| Overdue follow-up | agent | overdue loans → drafted e-mails → **human approves each send** |

Mail: set `MAILER_DSN` in `.env.local` (default `null://null` discards mail; use Mailpit/SMTP to see it).
