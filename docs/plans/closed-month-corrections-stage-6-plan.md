# Corrections in closed months (Shakir step 3, stage 6)

Status: version 2, 2026-12-17, changed after the review by Codex (section 10). Parts 1 and 2 are built and committed locally, 2026-12-17; parts 3, 4, 5 and the check (part 6) on 2026-12-19. Stage 6 is done.

## 1. Goal

A mistake in a closed month can be corrected without opening the month. The closed month keeps its figures. The opposite entry is posted with a date in an open month, is linked to the original, and has a reason.

Stage 5 (`period-lock-stage-5-plan.md`) refuses every change in a closed month. Stages 5 and 6 go live together.

## 2. What the code does today

Checked on 2026-12-17.

| Action | Today | In a closed month since stage 5 |
|---|---|---|
| Reverse a manual journal (`JournalEntryController::reverse`) | Opposite journal dated today; both get status `reversed`, so neither counts | Refused |
| Invoice or bill back to draft (`InvoiceReversionService`) | The same, through `JournalService::reverseInvoiceJournals`; stock is put back | Refused |
| Void a POS sale (`PosVoidService`) | The same; stock and money are put back, the bank line is dated today | Refused |
| Delete petty cash spending (`PettyCashLedger::reverse`) | The journal and the spending are deleted, the fund gets the money back | Refused |
| Delete a stock transfer (`deleteStockTransferJournal`) | The journal is deleted, the stock goes back | Refused |
| Undo a paid salary | Not possible in any month | Not possible |
| Cancel a cleared payment, a posted expense or revenue, or a completed bank transfer | Not possible in any month; only a manual journal, which leaves the document as it was | The same |

Facts that decide the design:

- Reports count only journals with status `posted`.
- Because the original of a closed month must keep its figures, it has to stay `posted`. Nothing on it can be saved, so the link must be on the new journal.
- `existingPostedJournal()` returns the journal of a document when one is posted. It is used by sales invoices, service invoices, COGS, customer and vendor payments, revenues and expenses. If an original stays posted and the document were posted again, no new journal would be made.
- A normal credit note is no exact opposite of an invoice: it always uses sales account 4100, while the invoice can use another revenue account, and it takes the cost of goods from the purchase price of today. A credit note typed by hand changes the inventory account but puts no stock back; only a completed sales return does.
- AR and AP reports read documents, not journals. An invoice that goes back to draft disappears from its old month there.
- Most of Brill's history comes from Zoho. Those journals have entry type `manual`, a text reference such as "Zoho Invoice INV-000783" and no document id. Reverse a journal therefore accepts them today, although a document belongs to them, and back to draft does not find them. The newer Zoho tool (`ZohoJournalWriter`) writes `automatic` journals with the document id; those behave like journals of the ERP.
- An invoice made from a retainer has a second journal (`retainer_to_invoice`) that no reversal covers.

## 3. The rule

1. **The month of the original is open:** everything works as today. Nothing changes.
2. **The month is closed:** the original stays posted. An opposite journal with the same accounts, contacts, currency, rate and amounts is posted in an open month.
3. The date of the opposite journal is today. The user can choose another date, not before the original, not in the future, and in an open month.
4. A reason is required.
5. An original can be reversed once. A reversal cannot be reversed; a new journal is posted instead.
6. Two people at once, a second click and a closing at the same moment give one correction or none.

## 4. What the user does for each document (closed month)

| Document | Correction |
|---|---|
| Manual journal | Button Reverse as today, with the date. Both journals show a link to each other |
| Sales invoice, unpaid | Button "Cancel with credit note". One approved credit note for the full invoice, dated in the open month, linked to it and applied, so the balance is zero. The invoice stays in its old month and is not set back to draft. Stock goes back. For a corrected invoice the user duplicates it |
| Bill, unpaid | The same with a debit note. Refused when the received stock is already used, as today |
| Invoice or bill with a payment, deposit, note or return, or an invoice made from a retainer | Refused with the reason. A partial correction is a normal credit or debit note |
| POS sale | Void as today. The opposite journals are posted, dated today like the bank line and the stock |
| Petty cash spending | The request, reimbursement and spending stay. A separate correction record in the open month gives the money back to the fund |
| Stock transfer | No new action. A transfer back in the open month does the same; its journal debits and credits the same account. The message says so |
| Imported Zoho invoice, bill, payment, credit or expense | No automatic correction. A normal credit or debit note, or a journal entry |

Odoo and Zoho correct a locked invoice or bill with a credit or debit note too. Odoo corrects a POS sale with a refund; the void of this ERP has the same result in the books.

## 5. How it is built

**Column** `journal_entries.reversal_of_id` (nullable, unique): the original of a reversal. The original itself is never saved.

**One service** `JournalReversal` in `Account/src/Services`: `reverse(JournalEntry $original, string $reason, ?string $date)`. It copies every line of the original with debit and credit exchanged, at the original rate, so tax, discount, revenue account, expense accounts and the original cost are exact. It updates the account balances. `JournalEntryController::reverse` and `reverseInvoiceJournals` use it, so the copy of lines exists once.

**Full credit and debit note.** A workflow of its own, not the approval of a normal note: `createCreditNoteJournal`, `createCreditNoteCOGSJournal` and `createDebitNoteJournal` are not called, because the invoice would then be reversed twice. The note has the lines, tax, currency and rate of the invoice. It is applied in full at the same rate, so no exchange difference arises.

**Order of locks,** always the same, in one transaction: the document, its journals by id, stock and bank rows, and last the row of `PeriodLock` with a shared lock when the reversal is posted. Closing locks only that row, so no circle is possible. Whether the old month is closed is read again under this lock. A second click finds the document already cancelled; the unique column is the second safety.

**Looking up the journal of a document.** Reversals keep their own reference (`..._reversal`; for a cancelled invoice `credit_note` and `credit_note_cogs`, for a cancelled bill `debit_note`, with the id of the note), so they are never taken for an original. In this stage no cancelled document can be posted again, so `existingPostedJournal()` and the repair command stay as they are. A test makes sure that the repair command adds nothing to a cancelled document.

**Reports.** Each reader that looks at `reference_type` or at documents is checked: `CompanyFigures`, `FinancialAnalyticsService`, `SalesAnalyticsService`, `SourceDocuments`, `JournalSource`, `ReportService`, AR and AP reports, subledger to GL, POS reports.

**Petty cash correction.** A table of its own: the spending, amount, date, reason, user. The current fund and later funds get the money once, like `PettyCashLedger::reverse` does today. Fund statements and category reports show it as a correction, not as negative spending. Imported spending without its own journal stays refused.

**Stock.** POS puts back the recorded movements, so recipe items return their ingredients. Invoices put back the quantities of their lines, bills take them out and refuse when there is not enough.

**Audit trail.** The records are written on the new journal, the note, the sale or the correction. The original journal gets no record of a change, because it does not change; its page shows the link.

**Zoho journals.** Reverse refuses a journal whose source is a Zoho document (invoice, bill, payment, credit, expense and their refunds), in open months too, because the document would stay as it is. Zoho journals, transfers and owner contributions can be reversed.

**Company and rights.** The company is checked on the original, the document, the customer or vendor, the accounts, the warehouse and the bank account.

## 6. Parts, one local commit each

| Part | Work | Done when |
|---|---|---|
| 1 Base | Column, `JournalReversal`, manual journals with the date, links on the journal page, Zoho rule | The trial balance of every closed month is the same before and after; both journals together are zero for each account |
| 2 Sales invoices | Cancel with credit note | AR, stock and inventory account agree; tested with tax, discount, own revenue account, foreign currency and a purchase price changed since |
| 3 Bills | Cancel with debit note | The same for AP, with inventory and expense lines |
| 4 POS | Void in a closed month, message for stock transfers | Stock, bank and books agree, also for recipe items |
| 5 Petty cash | Correction record | Fund balances, later funds, statements and books agree |
| 6 Check | Two connections at once, double click, closing at the same moment, other company, users without the right, English and Arabic in the browser, full smoke | All clean |

Every part is tested with `AuditAssertions`, and compares all reports of the closed month before and after.

## 7. Not in this stage

- Undoing a paid salary, and cancelling cleared payments, posted expenses, revenues and bank transfers. These are not possible today in any month, so they are a new function and not a correction of closed months. They get their own plan, one document type at a time. Until then: open the month, or a journal entry.
- Changing an old month by itself. The owner opens it on the Period Closing page.
- Cancelling approved credit and debit notes, returns and asset disposals.
- Year-end close (stays switched off).
- Approval by a second person.

## 8. Defaults until Shakir answers

1. The correction is dated today unless the user chooses another open day.
2. Corrections post to the same accounts as the original, not to a separate "prior period adjustment" account.
3. The right to correct is the existing right for the action (reverse journals, back to draft, void, approve petty cash). No new rights.

## 9. Risks

- A reconciled bank line stays; the opposite line is new and not reconciled.
- POS and petty cash reports that read documents can still show an old date differently. The books do not.
- The correction falls into the tax period of its new date. Whether that is right for a tax return is a question for the accountant.

## 10. Review by Codex, 2026-12-17

Each finding was checked in the code.

| Finding | Result |
|---|---|
| 1 Reversal taken for a live journal | Partly. Reversals have another reference, so the lookups do not find them. The risk is the original that stays posted when a document is posted again; that only happens with the postponed functions |
| 2 Full note is more than a mirrored journal | Correct. Mirroring was already planned; the separate workflow, retainers and deposits are added |
| 3 Stock and cost | Correct for a normal credit note, which this plan does not use. The original cost is mirrored, recipe ingredients already come back from their movements |
| 4 Petty cash | Correct. A correction record replaces the negative line |
| 5 Salary | Agreed, postponed. Checked: loans are only calculated when a payroll runs and have no balance, so an undo has no effect on them |
| 6 Payments, expenses, revenues, transfers | Agreed, postponed |
| 7 Zoho journals | Correct. Rule changed to refuse imported documents |
| 8 One transaction, one order of locks | Agreed and written down. Locking the period first is not needed, because closing locks only its own row |
| Wrong claims | Corrected: Zoho entry type, exchange difference, tax, Odoo and Zoho |
