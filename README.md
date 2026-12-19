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

Open [Campaign Copilot](http://127.0.0.1:8001). Both demo accounts use the password `demo-password`.

| Brand | Admin |
| --- | --- |
| Sunrise Yoga | admin1@example.com |
| Pixel Academy | admin2@example.com |

## Try a campaign

Each brand has 24 participants and a webinar dated the Wednesday of the previous calendar week. Each admin starts with a historical reminder showing 24 simulated deliveries. Eight participants attended without reviewing, eight reviewed, and eight missed the webinar. If the sample data is more than a week old, run `php artisan db:seed` again to update the demo dates.

1. Sign in as Sunrise Yoga and start a new chat.
2. Ask “Draft a review request for everyone who attended last week's webinar but hasn't left a review.” Expect a draft for eight recipients.
3. Check the recipient names, subject, and message, then click **Approve campaign**. Approval alone records zero deliveries.
4. Type **Send it** in the approval chat or click **Send campaign** on the card. If multiple approvals match, choose a card or type **Send #3** using the campaign number. The worker processes the queued job. Refresh the dashboard to see the updated count.
5. Ask “How many people got the last campaign?” Expect eight simulated deliveries once the worker finishes.

Try “Send it to the usual people” to check clarification, or start a new chat and ask for a thank-you for reviewers. Sign in as Pixel Academy to check that Sunrise Yoga's campaigns and chats are absent.

## Design decisions

- **Tool calling.** [ChatController](app/Http/Controllers/ChatController.php) gives Groq up to six steps to list events, search participants, create a draft, or check stats. [CampaignTools](app/Agent/CampaignTools.php) runs these operations and records the admin, brand, arguments, and result in `tool_calls`.
- **Brand isolation.** Laravel derives the brand from the authenticated admin. It checks event ownership and validates the entire recipient list against that brand before saving the draft in a transaction.
- **Human approval.** An authenticated dashboard action approves a draft. Laravel stores the approving admin, time and conversation on the campaign. Each approved campaign remains accessible from its card after logout. The send action checks brand ownership and atomically marks the campaign queued. If the worker exhausts its retries, the campaign becomes available to queue again.
- **Retry safety.** [SendCampaign](app/Jobs/SendCampaign.php) changes an approved campaign to sent and timestamps pending recipients in a single transaction. A failed transaction rolls back. A repeat job skips an already sent campaign. A unique campaign and participant pair prevents duplicate recipient rows.
- **Conversation context.** The dashboard retains the full conversation. Groq receives up to five previous turns plus the saved event ID, audience filters, and campaign ID when available. Participant search returns only a count to Groq. Laravel attaches the exact IDs from the latest successful search in the current request and loads names separately for the dashboard. A missing, empty or failed search prevents drafting. Omitting the review filter includes attendees regardless of review status.

## Tests

```bash
php artisan test
```

The suite uses in-memory SQLite and simulated model replies. It covers login protection, chat isolation, follow-up context, audience selection, drafting, approval after re-login, cross-brand requests, database queue processing and retries. Tests run without a live Groq key.

## What I would improve next

- Update delivery progress automatically while the worker runs.
- Add a token budget for long replies and large tool results. The five-turn history limit only bounds the number of previous exchanges.
- Define retention and redaction rules for chat history and tool logs before using real participant data.
