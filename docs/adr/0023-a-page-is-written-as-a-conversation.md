# 23. A page is written as a conversation

Date: 2026-12-10. Status: accepted, amended on 2026-12-10, built on 2026-12-10 (#155 to #160). Amends ADR 3.

## Context

ADR 3 gives the content screen three forms: a brief, a change on the whole
draft, and one section written again. Each request is a new call that knows
only the current document: nothing of the requests before it is sent, and
the editor sees a table of the last calls with their kind, never their text.
An editor who writes "shorter, as I said above" is not understood, and the
model never says what it did or why it left something out.

The parts of a conversation already exist. The port of the AI
(`Generation\Ai\Gateway\GatewayMessage`) carries user and assistant messages and the
results of tools, on both hosts. The ledger (`cms_page_generation`) is an
ordered list, by page and language, of every request, the document it gave,
what it left out, the corrections by hand, who asked and when. A tool loop,
though, cannot be suspended from one HTTP request to the next: the state of
the provider in a response is opaque. A turn of a conversation is a new call
that sends the past exchanges again as text.

## Decision

The brief and the requests that follow it are one thread, shown on the
content screen in place of the change form and of the history table. Each
turn is still a `revision` or a `section` request of today
(`Generation\GenerationRequest`): a chip on the input, set by picking a
section, makes the turn a `section` request. The panel of the screen gets
three tabs: the thread, with the input fixed at its foot; the sections of
the draft; the previous drafts. A page with no brief yet opens on an empty
thread, where the first message is the brief. The draft lock
(`draft_version`) and its checks before the call and before the write are
unchanged.

- **One thread per page and language.** A thread is the rows of the ledger
  since the last brief of the page in that language. A new brief opens a new
  thread. Translations stay out of it: they keep their own banner. A
  catalogue item of Thelia gets the same thread, through the same
  controller.
- **Stored in the ledger.** `cms_page_generation` gains one column, `reply`.
  No table is added: the ledger is already the source of the history, and
  two tables would hold the same rows twice. The port
  `Generation\Ledger\GenerationLedger` gains the field; no other port
  changes, and the gateway is untouched.
- **The model answers the editor.** The envelope of the document
  (ADR 7) gains an optional `reply`, 600 characters at most: what the model
  did and what it could not do. The server works out which sections changed
  between the draft before the turn and the draft after it, and shows that
  list next to the reply. The list is true whatever the reply says.
  Since 2026-12-23 the reply and `left_out` are in the language of the back
  office of whoever asks, the document in the language edited.
- **A bounded history.** The past requests and replies of the thread go to
  the model as user and assistant messages before the current prompt:
  10 turns and 6,000 characters at most, the most recent kept. Past
  documents are never sent: the current document is the state, and the
  prompt says it prevails over anything said before. A file joined to the
  request is for the last request only, and the prompt says so: the gateway
  puts untrusted content ahead of the first user message, so ahead of the
  oldest turn. A past turn with no reply is sent with a short stand-in,
  because an empty assistant message is refused. The two bounds are checked
  against the tokens of a real thread before the feature is released.
- **One request per turn.** A turn is one request that answers with a
  stream of events (ADR 5, unchanged). The reply shows once the turn is
  done, when the screen reloads; it is not streamed as it is written.
- **Going back is Undo and Redo.** Every turn keeps the draft it replaces,
  as today. No "go back before this turn" in this version.
- **Rights.** Talking to the model takes `admin.cms.generate`, as a request
  does today. Whoever can open the content screen reads the thread. The
  thread is shared by every editor of the page and language, like the undo
  stack, and each turn is signed with its author.

## Consequences

- One column more on both hosts: a version of the Thelia module with an
  update file, and the table declared to the Symfony host. The ledger
  contract covers the new field on both adapters.
- Each turn costs what a request costs today, plus the history, which stays
  small next to the document. A chat invites more turns than a form: the
  tokens by turn are measured on a real thread before the bounds are kept.
  Measured on 2026-12-10, on a thread of eight turns: a change read 17,000 to
  18,000 tokens, of which the history was 800 to 3,100 characters, and after
  seven turns the history used half of its bound. The bounds are kept.
- Two editors on the same page see their turns mixed in one thread. The
  second call while one runs is refused, as today, and a write on a draft
  that moved is refused by the lock.
- Left for later: an interview before the first draft (questions before
  writing), a model that edits by operations on sections (it would replace
  ADR 3 and ADR 7), a reply streamed as it is written, going back before a
  turn, and a summary of long threads.

## Amendment of 2026-12-10

- **The changed sections are stored.** Undo, Redo and putting a previous
  draft back write nothing to the ledger, so the document of the row before
  a turn is not always the draft the turn started from: compared with it,
  the list would name sections the turn did not touch. The generator works
  the list out when it writes the row, from the draft it was given, and the
  ledger keeps it in a second column, `changed_sections` (a JSON list of
  section ids). The port `GenerationLedger` gains two fields, not one.
- **A brief that wrote nothing opens no thread.** A refused, failed or
  running brief is a turn of the thread it was asked in; the thread opens at
  the latest brief that wrote a draft. Without one, every turn read is in
  the thread, the latest 200 rows at most, and the thread says when it
  starts earlier.
- **The section a request was about** is kept with the text of the request
  (key `section` of the JSON of the brief), so a section turn that changed
  nothing still names its section.
- **What counts as a change of a section.** A section is changed when it is
  new, when its component, props or appearance differ (the keys of an
  object in any order), or when it is gone; the ids of the sections gone
  come after the others. A section moved and otherwise kept is not changed.
  A brief changes every section it writes.
- **The judge of a joined file reads the last request.** It ran on a
  request with no assistant message, and read the first message of the
  user. With the history, a change asked with a file would have gone
  unjudged, and the judge would have read the oldest turn. The judge now
  runs on every request whose last message is the user's and reads that
  message; a correction of a call already judged (same correlation id,
  same files) takes the verdict given on its first turn and makes no call.
