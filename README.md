# Campaign Copilot

A brand admin can describe an audience in plain English, review a campaign draft, and approve it before sending. Laravel records simulated deliveries in SQLite. No email or text messages leave the app.

## Run locally

Use PHP 8.3 or later with PDO SQLite, Composer, and a Groq API key for live chat. The dashboard uses Blade and static CSS, so the steps below work without a frontend build.

From a fresh checkout, run these commands in the project root.

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
```

Set the following values in your local `.env`. Replace the placeholder with your own Groq key and keep it out of Git.

```dotenv
GROQ_API_KEY=your-key-here
GROQ_MODEL=openai/gpt-oss-20b
DB_CONNECTION=sqlite
QUEUE_CONNECTION=database
```

Start the web server in one terminal.

```bash
php artisan serve --port=8001
```

Start the queue worker in a second terminal from the same directory.

```bash
php artisan queue:work
```

Open [Campaign Copilot](http://127.0.0.1:8001). All three demo accounts use the password `demo-password`.

| Brand | Admin |
| --- | --- |
| Sunrise Yoga | admin1@example.com |
| Pixel Academy | admin2@example.com |
| Tech Solutions | admin3@example.com |

## Try a campaign

Each brand has 24 participants and a webinar dated the Wednesday of the previous calendar week. Eight participants attended without reviewing, eight reviewed, and eight missed the webinar. If the sample data is more than a week old, run `php artisan db:seed` again to update the demo dates.

1. Sign in as Sunrise Yoga and start a new chat.
2. Ask “Draft a review request for everyone who attended last week's webinar but hasn't left a review.” Expect a draft for eight recipients.
3. Read the subject and message, then click **Approve campaign**. Approval alone records zero deliveries.
4. Type **Send it** in the same chat. The worker processes the queued job. Refresh the dashboard to see the updated count.
5. Ask “How many people got the last campaign?” Expect eight simulated deliveries once the worker finishes.

Try “Send it to the usual people” to check clarification, or start a new chat and ask for a thank-you for reviewers. Sign in as Pixel Academy to check that Sunrise Yoga's campaigns and chats are absent.

## Design decisions

- **Tool calling.** [ChatController](app/Http/Controllers/ChatController.php) gives Groq up to six steps to list events, search participants, create a draft, or check stats. [CampaignTools](app/Agent/CampaignTools.php) runs these operations and records the admin, brand, arguments, and result in `tool_calls`.
- **Brand isolation.** Laravel derives the brand from the authenticated admin. It checks event ownership and validates the entire recipient list against that brand before saving the draft in a transaction.
- **Human approval.** An authenticated dashboard action approves a draft. Laravel remembers the campaign and chat in the session. The explicit “Send it” command checks these values and the campaign's status before dispatching the job.
- **Retry safety.** [SendCampaign](app/Jobs/SendCampaign.php) changes an approved campaign to sent and timestamps pending recipients in a single transaction. A failed transaction rolls back. A repeat job skips an already sent campaign. A unique campaign and participant pair prevents duplicate recipient rows.
- **Conversation context.** The dashboard retains the full conversation. Groq receives up to five previous turns plus the saved event ID, audience filters, and campaign ID when available. Participant search returns IDs and names. Emails and notes stay out of search results.

## Tests

```bash
php artisan test
```

The suite uses in-memory SQLite and simulated model replies. It covers login protection, chat isolation, follow-up context, audience selection, drafting, approval and queue dispatch. Tests run without a live Groq key.

## What I would improve next

- Show recipient names before approval and update delivery progress automatically while the worker runs.
- Add integration tests that run the queue job twice and verify the original delivery timestamps, plus cross-brand tests for campaign approval and sending.
- Add a token budget for long replies and large tool results. The five-turn history limit only bounds the number of previous exchanges.
- Define retention and redaction rules for chat history and tool logs before using real participant data.
