# AI usage log

## Tools I used

- **OpenAI Codex** helped me learn Laravel, review my code, and implement parts of the app. I used an earlier Campaign Copilot project as a reference while building this version step by step. Codex also edited files directly, including the campaign models and migrations, Groq integration, chat history, dashboard, and tests. It helped draft the README and this log.
- **Groq** runs the model used by the app. I tested with `openai/gpt-oss-20b`. The model interprets requests, chooses tools, and drafts messages. Laravel checks brand ownership, handles approval, and queues simulated deliveries.

## Prompts that shaped the implementation

These are paraphrases of my development prompts.

| What I asked | How it affected the project |
| --- | --- |
| Explain Laravel migrations and Eloquent using examples from Node.js, Python, and SQL. | I learned how the foreign keys and model relationships connect admins, brands, and participants. |
| Can we reduce the number of tables and still track reviews and deliveries? | We stored `reviewed_at` on attendance records and `sent_at` on campaign recipients. This assumes one review state per participant and event. |
| Check my AI integration. I use Groq. | We checked the configuration, corrected the endpoint, and tested a tool call with synthetic delivery counts. |
| Let admins start new chats and reopen old conversations. | We added persistent conversations scoped to the admin and brand. |
| Will sending the whole history to Groq increase context usage? | We limited previous messages to five exchanges and kept the selected event, audience filters, and campaign ID separately. |

## Mistakes and corrections

### 1. The first chat controller used the wrong provider

Codex initially supplied a controller that read `services.openai` and called the OpenAI endpoint. My Laravel configuration used `services.llm.groq`. After I asked Codex to check the integration, it updated the controller to use the configured Groq key, model, and endpoint. A live check with synthetic data confirmed that Groq requested `get_campaign_stats` and answered using the returned counts.

### 2. The model misunderstood “last week”

On December 20, 2026, the model said the December 9 webinar was too old. The previous Monday through Sunday was December 7–13. We moved the date calculation into Laravel and included both dates in the system prompt. I retried the request on the dashboard and confirmed it worked.

### 3. The model suggested an event ID it had no evidence for

When I asked for “the usual people,” the model asked whether I meant event ID 5. The seeded database had event IDs 1, 2, and 3. We changed the prompt to ask which participants to target and to use event IDs returned by the event lookup. Laravel also checks that the event belongs to the signed-in admin's brand.

## Verification

I tried the draft, approval, and send flow with seeded data. Campaign 3 reached the `sent` state with eight simulated delivery timestamps. The automated tests use fake model replies to check the Laravel workflow. They cannot guarantee that a live model will interpret every prompt correctly.
