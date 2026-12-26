# Import templates (Sprint 25D)

HQ → Admission downloads these. **The rows are made-up examples to show the shape; replace them with
the official figures** (MCC, KEA, JoSAA closing ranks; NTA marks-to-rank from the official result).

| File                | Columns                                                                                             | Notes                                                                                                                                                               |
| ------------------- | --------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `closing-ranks.csv` | `institute, course, category, closing_rank` required; `round, quota, gender, opening_rank` optional | One file per counselling and year. Importing replaces that counselling and year. Ranks may carry commas; lines without an institute or rank are skipped and counted |
| `marks-to-rank.csv` | `marks, rank`                                                                                       | One file per exam and year, highest marks first. At least two lines                                                                                                 |

Other HQ data has its own screen: scholarships and counselling dates (HQ → Admission), syllabi and past papers (HQ → Content, PDF upload with AI extraction and expert review), and contributed questions (Word file with the Mayura template).
