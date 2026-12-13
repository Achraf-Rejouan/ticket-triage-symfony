# Evaluation labels: AI review sample

## Reviewer

- **Reviewer:** AI agent (opencode, DeepSeek V4.1 Flash Free).
- **Not a human reviewer.** This is an AI label check, not human annotation and not an
  independent second annotator.
- **Conflict of interest:** the same agent family wrote the dataset labels (the dataset README
  names DeepSeek V4.1 Flash). The check is therefore weak and non-independent.

## Method

1. The 30 sample texts were extracted from this file into a temporary file with no labels.
2. The agent assigned `category`, `priority` and `language` from the PRD §4 definitions and the
   label definitions in `data/eval/README.md`, and saved the answers before comparing them.
3. The answers were compared with the dataset labels. The dataset file was not modified.
4. Blindness caveat: two sample labels had been visible in earlier conversation context
   (`eval-0035` and `eval-0039`), although both answers were decided from the ticket text. The
   main weakness is the shared agent family, not those two rows.

## Agreement (AI agent vs dataset labels)

| Field | Agreement | Rate |
|---|---|---|
| category | 26 / 30 | 0.867 |
| priority | 26 / 30 | 0.867 |
| language | 30 / 30 | 1.000 |

These are **AI-versus-dataset agreement rates, not human agreement**. The sample is small and
the reviewer shares the label author's model family.

## Disagreeing tickets

The agent's answer is listed first, the dataset label second. No label was changed.

| # | id | Field | Agent | Dataset | One-line reason |
|---|---|---|---|---|---|
| 3 | `eval-0037` | category | `feature_request` | `account_access` | The ticket asks to add a second notification address, a capability that does not exist; I read that as a feature request, while the label treats it as account management. |
| 4 | `eval-0013` | priority | `high` | `medium` | A new colleague never received the invitation and is absent from the pending list; I read that as a blocked workflow, while the label says degraded impact. |
| 9 | `eval-0083` | category | `account_access` | `other` | The request is to suspend a deceased person's account and recurring charges; I mapped it to account management, while the label places a bereavement/closure request in other. |
| 15 | `eval-0101` | category | `other` | `technical_issue` | It asks whether planned maintenance is scheduled; there is no failure, so I read it as a general question, while the label uses technical_issue for maintenance. |
| 18 | `eval-0017` | priority | `high` | `medium` | An invitation never arrived, so a new colleague cannot join; I read that as blocked, while the label says degraded impact. |
| 23 | `eval-0095` | priority | `low` | `medium` | It asks a data-retention policy question for the legal team; I saw no impact on the user's work, while the label uses medium for the compliance context. |
| 25 | `eval-0049` | category | `other` | `technical_issue` | It asks whether planned maintenance is scheduled; there is no failure, so I read it as a general question, while the label uses technical_issue for maintenance. |
| 29 | `eval-0066` | priority | `urgent` | `high` | A data-access request is past its one-month legal deadline; I read the missed regulatory deadline as urgent, while the label uses high. |

## Dataset status

- Dataset sha256: `d52fa74ac74a8a71e3d1523e3cd2617f358968c19471d61fb30a3fd86fc40360`
- **No label was changed.** The evaluation reports were produced with these labels and remain
  valid for the dataset as it stands.
- If the owner approves any correction, the old reports move to `docs/evidence/archive/` and the
  rules and LLM evaluations are re-run on the new hash.

## Sample

The 30 fixed-seed entries are kept below for traceability. The labels shown are the unchanged
dataset labels, not the AI answers; the differences are listed above.

### 1. `eval-0035`

**Subject:** Copy of a receipt for expenses

**Body:** Could you send me a copy of the June receipt? I need it for an expense claim, no rush.

- category: `billing`
- priority: `low`
- language: `en`

### 2. `eval-0039`

**Subject:** TVA absente sur la facture

**Body:** La facture de novembre ne mentionne pas mon numéro de TVA intracommunautaire. Mon comptable aimerait la version corrigée, mais ce n'est pas bloquant pour le paiement.

- category: `billing`
- priority: `medium`
- language: `fr`

### 3. `eval-0037`

**Subject:** Ajouter une adresse de secours

**Body:** Est-il possible d'ajouter une deuxième adresse email à mon compte pour les notifications ? Simple question, rien ne bloque de mon côté.

- category: `account_access`
- priority: `low`
- language: `fr`

### 4. `eval-0013`

**Subject:** الدعوة ما وصلتش

**Body:** عزمت زميلة جديدة البارح الصباح. ما وصلها الرابط واسمها ما يظهرش في قائمة المنتظرين. تنجموا تشوفوا؟

- category: `account_access`
- priority: `medium`
- language: `ar`

### 5. `eval-0116`

**Subject:** تهديدات في الكومونتيرات

**Body:** واحد يحط تهديدات على الفريق متاعي في الكومونتيرات. بلغنا زوز مرات وما فماش جواب. يزي نحوه قبل ما تكبر الحكاية.

- category: `other`
- priority: `high`
- language: `ar`

### 6. `eval-0114`

**Subject:** Déconnexion toutes les dix minutes

**Body:** Je suis déconnecté automatiquement après une dizaine de minutes, même sans fermer l'onglet. Je peux me reconnecter à chaque fois, mais cela ralentit beaucoup mon travail.

- category: `account_access`
- priority: `medium`
- language: `fr`

### 7. `eval-0021`

**Subject:** Timestamped export needed by 6 pm

**Body:** We must send a timestamped export to our regulator before 6 pm today, and this capability does not exist yet. Without it we lose the contract. Can this be delivered today?

- category: `feature_request`
- priority: `urgent`
- language: `en`

### 8. `eval-0089`

**Subject:** الوضع الليلي

**Body:** هل يمكن إضافة مظهر داكن؟ أعمل متأخراً والشاشة البيضاء متعبة للعين. ليس عاجلاً، مجرد اقتراح.

- category: `feature_request`
- priority: `low`
- language: `ar`

### 9. `eval-0083`

**Subject:** Urgent closure after a death

**Body:** My father died yesterday. I need to suspend his account and recurring charges immediately. What is the priority procedure?

- category: `other`
- priority: `urgent`
- language: `en`

### 10. `eval-0063`

**Subject:** الخلاص ما يمشيش والكوموند حابس

**Body:** السلام، كل مرة نحاول نخلص الفاتورة يطلعلي رفض. الكارت باهي ونستعملو في بلاصات أخرى. الكوموند متاعي حابس من أمس، شنية الحل؟

- category: `billing`
- priority: `high`
- language: `ar`

### 11. `eval-0082`

**Subject:** لوحة الإحصائيات بطيئة

**Body:** صفحات الإحصاءات تستغرق أحياناً أكثر من عشرين ثانية، خصوصاً صباح الاثنين. لا تمنعنا من العمل لكنها مزعجة.

- category: `technical_issue`
- priority: `medium`
- language: `ar`

### 12. `eval-0070`

**Subject:** تصدير موقّت مطلوب اليوم

**Body:** يجب إرسال تصدير موقّت إلى الجهة التنظيمية قبل السادسة مساءً، وهذه الوظيفة غير موجودة بعد. بدونها نخسر العقد. هل يمكن تنفيذها اليوم؟

- category: `feature_request`
- priority: `urgent`
- language: `ar`

### 13. `eval-0079`

**Subject:** Modifier le nom affiché

**Body:** Bonjour, comment puis-je changer le nom qui apparaît à côté de mes commentaires ? Je ne trouve pas l'option dans les préférences.

- category: `account_access`
- priority: `low`
- language: `fr`

### 14. `eval-0112`

**Subject:** لا أستطيع إتمام الدفع

**Body:** كل محاولة لدفع الفاتورة ترفض برسالة «العملية غير مسموحة»، مع أن البطاقة تعمل في متاجر أخرى. طلبي متوقف ولا يمكنني إكماله.

- category: `billing`
- priority: `high`
- language: `ar`

### 15. `eval-0101`

**Subject:** سؤال عن الصيانة

**Body:** مرحباً، هل توجد صيانة مبرمجة نهاية هذا الأسبوع؟ نريد إبلاغ عملائنا، الأمر لمجرد العلم.

- category: `technical_issue`
- priority: `low`
- language: `ar`

### 16. `eval-0002`

**Subject:** Charged twice for the annual plan

**Body:** My card was charged twice for the annual plan this morning — two payments of $349. The money has left my account and I only have one subscription. I need this reversed today.

- category: `billing`
- priority: `urgent`
- language: `en`

### 17. `eval-0011`

**Subject:** Threats in comments, reported twice

**Body:** A user is posting threats against my team in the comments. We reported it twice with no response. Please remove it before the situation gets worse.

- category: `other`
- priority: `high`
- language: `en`

### 18. `eval-0017`

**Subject:** Invitation jamais reçue

**Body:** J'ai invité une nouvelle collègue hier matin. Elle n'a jamais reçu le lien et son adresse n'apparaît pas dans la liste des membres en attente. Pouvez-vous vérifier ?

- category: `account_access`
- priority: `medium`
- language: `fr`

### 19. `eval-0047`

**Subject:** Password reset email never arrives

**Body:** I requested a reset three times and no email arrives, not even in spam. I have been unable to sign in since yesterday. Please help.

- category: `account_access`
- priority: `high`
- language: `en`

### 20. `eval-0096`

**Subject:** The whole service is down

**Body:** Since 08:00 the app returns a 503 for everyone in the company. We cannot process a single order. This is critical — please investigate now.

- category: `technical_issue`
- priority: `urgent`
- language: `en`

### 21. `eval-0060`

**Subject:** الإشعارات تجي متأخرة

**Body:** إشعارات الكوموندات الجديدة تجي متأخرة ساعتين ولا ثلاثة من نهار. توصل في الآخر، أما نخسروا برشا وقت.

- category: `technical_issue`
- priority: `medium`
- language: `ar`

### 22. `eval-0030`

**Subject:** Barcode scanning for the warehouse app

**Body:** Our warehouse cannot start inventory on Monday without mobile barcode scanning. Everything is on paper today and the project is completely blocked.

- category: `feature_request`
- priority: `high`
- language: `en`

### 23. `eval-0095`

**Subject:** Combien de temps gardez-vous les données ?

**Body:** Bonjour, combien de temps conservez-vous l'historique des demandes après la fermeture d'un compte ? Notre service juridique prépare sa politique interne.

- category: `other`
- priority: `medium`
- language: `fr`

### 24. `eval-0064`

**Subject:** Timezone label looks wrong

**Body:** Activity timestamps show UTC even though we are in London. Not urgent — just flagging it for a future release.

- category: `technical_issue`
- priority: `low`
- language: `en`

### 25. `eval-0049`

**Subject:** Fenêtre de maintenance prévue ?

**Body:** Bonjour, y a-t-il une maintenance planifiée ce week-end ? Nous aimerions prévenir nos clients, c'est juste pour information.

- category: `technical_issue`
- priority: `low`
- language: `fr`

### 26. `eval-0038`

**Subject:** شكراً وسؤال سريع

**Body:** شكراً على المساعدة الأسبوع الماضي، كل شيء يعمل. سؤال فقط: هل الدعم متاح يوم السبت؟

- category: `other`
- priority: `low`
- language: `ar`

### 27. `eval-0075`

**Subject:** تغيير الاسم الظاهر

**Body:** مرحباً، كيف يمكنني تغيير الاسم الذي يظهر بجانب تعليقاتي؟ لم أجد الخيار في الإعدادات.

- category: `account_access`
- priority: `low`
- language: `ar`

### 28. `eval-0117`

**Subject:** Le tableau de bord est très lent

**Body:** Les pages de statistiques mettent parfois plus de vingt secondes à s'ouvrir, surtout le lundi matin. Ce n'est pas bloquant mais c'est pénible pour l'équipe.

- category: `technical_issue`
- priority: `medium`
- language: `fr`

### 29. `eval-0066`

**Subject:** طلب الوصول إلى بياناتي متأخر

**Body:** طلبت نسخة من كل البيانات المتعلقة بي منذ أكثر من شهر. المهلة القانونية شهر واحد ولم أتلق شيئاً. أرجو معالجة الطلب بسرعة.

- category: `other`
- priority: `high`
- language: `ar`

### 30. `eval-0056`

**Subject:** Unauthorized charge after cancellation

**Body:** I cancelled in October, but a $199 charge appeared on my card yesterday. I never authorised it and I need the money back before the weekend.

- category: `billing`
- priority: `urgent`
- language: `en`
