# Chapter 6: search for dangerous calls

Command run in the API project (PowerShell):

```
Get-ChildItem app,routes,bootstrap,database -Recurse -Filter *.php | Select-String -Pattern 'DB::raw|whereRaw|orderByRaw|selectRaw|shell_exec|exec\(|system\(|passthru|unserialize|eval\('
```

Command run in the React project:

```
Get-ChildItem src -Recurse -Include *.jsx,*.js | Select-String -Pattern 'dangerouslySetInnerHTML|innerHTML|document.write|eval\('
```

| # | File:line | Call | Justified or fixed? | Reason |
| --- | --- | --- | --- | --- |
| 1 | `app/Http/Controllers/ListingController.php` (search) | `whereRaw("title LIKE ? ESCAPE '!'", [...])` | Justified | The SQL text is a constant. The user's text is passed as a **binding** (`?`). `%`, `_` and `!` typed by the user are escaped, so they are searched literally. Raw SQL is needed because the `ESCAPE` clause has no query-builder method. Test: `SqlInjectionTest`. |
| 2 | (React, all files) | `dangerouslySetInnerHTML`, `innerHTML` | No hit | Forbidden by the ESLint rule of Chapter 2; test: `Comment.test.jsx`. |
| 3 | (all PHP) | `shell_exec`, `exec`, `system`, `passthru`, `proc_open` | No hit | CampusMarket never starts a program. Test: `ForbiddenFunctionsTest`. |
| 4 | (all PHP) | `unserialize` | No hit | Nothing is rebuilt from user data. Test: `ForbiddenFunctionsTest`. |
| 5 | (all PHP) | `eval` | No hit | Not used. Test: `ForbiddenFunctionsTest`. |

If your search finds another line, add a row: file, call, and either "fixed" with the fix or "justified" with the reason.
