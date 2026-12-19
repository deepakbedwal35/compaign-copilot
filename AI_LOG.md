# AI usage log

## How I approached the assignment

I started by mapping out what the admin needed to do. They describe an audience, review the recipients and message, approve the draft, then send it and check delivery. 

I worked on the database relationships, sample data, login, and campaign tools first. I called the tools directly in Laravel Tinker before connecting the chat interface. That gave me a way to check the model's answers against the database. For example, I knew the sample webinar had eight attendees who hadn't left a review and eight who had.

## Where I used AI

- **OpenAI Codex** helped me understand Laravel concepts using examples from Node.js, Python, and SQL. I used it to review my code and implement parts of the application, including migrations, the Groq integration, chat history, dashboard, and automated tests. It also helped draft the documentation and this log.
- **Groq** hosted the model I tested, `openai/gpt-oss-20b`. It interprets the admin's request, selects tools, and drafts messages. I kept approval in the dashboard. Laravel checks ownership and approval before it queues a simulated delivery.

## Prompts and decisions

These are paraphrases of my main prompts to Codex.

| What I asked | Decision and reason |
| --- | --- |
| Can we simplify the schema while keeping review and delivery history? | I chose `reviewed_at` on attendance records and `sent_at` on campaign recipients. The assignment only needs one review state per participant and event, and one delivery per recipient and campaign. |
| Will sending every previous message to Groq increase context usage? | I limited the history sent to Groq to five exchanges. The app keeps the event ID, audience filters, and campaign ID separately so follow-up questions can still refer to earlier selections. |
| What happens if an admin approves two drafts or logs out before sending? | I asked Codex to save approval details in the database and give each approved campaign its own Send button. When several campaigns qualify, the admin chooses one. |
| Can the admin see the recipients without sending their names to Groq? | The participant search returns only a count to the model. Laravel keeps the matching IDs for the draft and loads names separately for the admin's preview. |

## Issues I found while testing

### The model calculated the wrong week

On December 20, 2026, the model rejected a December 9 webinar as too old. The previous calendar week was December 7–13. I reported the response to Codex, which moved the calculation into Laravel and passed the exact dates to the model. I repeated the request on the dashboard and confirmed it worked.

### The model guessed an event ID

When I asked for “the usual people,” the model suggested event ID 5. The sample database only had IDs 1, 2, and 3. I wanted the assistant to ask who should receive the message. We revised the prompt to ask one audience question and use event IDs returned by the lookup tool. Laravel independently checks that the event belongs to the admin's brand.

## What I verified

I tried the draft, approval, and send flow with sample data. Campaign 3 reached `sent` with eight simulated delivery timestamps. I also asked Codex to add tests for cross-brand access and queue retries. The retry test runs the job again after advancing the clock and checks that every recipient keeps the original delivery timestamp.
