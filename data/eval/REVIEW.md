# Evaluation labels: human review sample

Thirty tickets sampled from `data/eval/tickets.jsonl` with a fixed seed:

```python
random.Random(20261212).sample(ids, 30)
```

The sample is fixed; rerunning the command above returns these ids. The agreement rate is
**not** filled in here. It is recorded after the owner reviews the labels by hand.

For each ticket, tick each field that agrees with the label. Use the blank line to record a
correction. Do not change the dataset until every entry has been reviewed.

## 1. `eval-0035`

- category: `billing`
- priority: `low`
- language: `en`

**Subject:** Copy of a receipt for expenses

**Body:** Could you send me a copy of the June receipt? I need it for an expense claim, no rush.

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 2. `eval-0039`

- category: `billing`
- priority: `medium`
- language: `fr`

**Subject:** TVA absente sur la facture

**Body:** La facture de novembre ne mentionne pas mon numéro de TVA intracommunautaire. Mon comptable aimerait la version corrigée, mais ce n'est pas bloquant pour le paiement.

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 3. `eval-0037`

- category: `account_access`
- priority: `low`
- language: `fr`

**Subject:** Ajouter une adresse de secours

**Body:** Est-il possible d'ajouter une deuxième adresse email à mon compte pour les notifications ? Simple question, rien ne bloque de mon côté.

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 4. `eval-0013`

- category: `account_access`
- priority: `medium`
- language: `ar`

**Subject:** الدعوة ما وصلتش

**Body:** عزمت زميلة جديدة البارح الصباح. ما وصلها الرابط واسمها ما يظهرش في قائمة المنتظرين. تنجموا تشوفوا؟

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 5. `eval-0116`

- category: `other`
- priority: `high`
- language: `ar`

**Subject:** تهديدات في الكومونتيرات

**Body:** واحد يحط تهديدات على الفريق متاعي في الكومونتيرات. بلغنا زوز مرات وما فماش جواب. يزي نحوه قبل ما تكبر الحكاية.

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 6. `eval-0114`

- category: `account_access`
- priority: `medium`
- language: `fr`

**Subject:** Déconnexion toutes les dix minutes

**Body:** Je suis déconnecté automatiquement après une dizaine de minutes, même sans fermer l'onglet. Je peux me reconnecter à chaque fois, mais cela ralentit beaucoup mon travail.

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 7. `eval-0021`

- category: `feature_request`
- priority: `urgent`
- language: `en`

**Subject:** Timestamped export needed by 6 pm

**Body:** We must send a timestamped export to our regulator before 6 pm today, and this capability does not exist yet. Without it we lose the contract. Can this be delivered today?

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 8. `eval-0089`

- category: `feature_request`
- priority: `low`
- language: `ar`

**Subject:** الوضع الليلي

**Body:** هل يمكن إضافة مظهر داكن؟ أعمل متأخراً والشاشة البيضاء متعبة للعين. ليس عاجلاً، مجرد اقتراح.

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 9. `eval-0083`

- category: `other`
- priority: `urgent`
- language: `en`

**Subject:** Urgent closure after a death

**Body:** My father died yesterday. I need to suspend his account and recurring charges immediately. What is the priority procedure?

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 10. `eval-0063`

- category: `billing`
- priority: `high`
- language: `ar`

**Subject:** الخلاص ما يمشيش والكوموند حابس

**Body:** السلام، كل مرة نحاول نخلص الفاتورة يطلعلي رفض. الكارت باهي ونستعملو في بلاصات أخرى. الكوموند متاعي حابس من أمس، شنية الحل؟

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 11. `eval-0082`

- category: `technical_issue`
- priority: `medium`
- language: `ar`

**Subject:** لوحة الإحصائيات بطيئة

**Body:** صفحات الإحصاءات تستغرق أحياناً أكثر من عشرين ثانية، خصوصاً صباح الاثنين. لا تمنعنا من العمل لكنها مزعجة.

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 12. `eval-0070`

- category: `feature_request`
- priority: `urgent`
- language: `ar`

**Subject:** تصدير موقّت مطلوب اليوم

**Body:** يجب إرسال تصدير موقّت إلى الجهة التنظيمية قبل السادسة مساءً، وهذه الوظيفة غير موجودة بعد. بدونها نخسر العقد. هل يمكن تنفيذها اليوم؟

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 13. `eval-0079`

- category: `account_access`
- priority: `low`
- language: `fr`

**Subject:** Modifier le nom affiché

**Body:** Bonjour, comment puis-je changer le nom qui apparaît à côté de mes commentaires ? Je ne trouve pas l'option dans les préférences.

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 14. `eval-0112`

- category: `billing`
- priority: `high`
- language: `ar`

**Subject:** لا أستطيع إتمام الدفع

**Body:** كل محاولة لدفع الفاتورة ترفض برسالة «العملية غير مسموحة»، مع أن البطاقة تعمل في متاجر أخرى. طلبي متوقف ولا يمكنني إكماله.

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 15. `eval-0101`

- category: `technical_issue`
- priority: `low`
- language: `ar`

**Subject:** سؤال عن الصيانة

**Body:** مرحباً، هل توجد صيانة مبرمجة نهاية هذا الأسبوع؟ نريد إبلاغ عملائنا، الأمر لمجرد العلم.

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 16. `eval-0002`

- category: `billing`
- priority: `urgent`
- language: `en`

**Subject:** Charged twice for the annual plan

**Body:** My card was charged twice for the annual plan this morning — two payments of $349. The money has left my account and I only have one subscription. I need this reversed today.

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 17. `eval-0011`

- category: `other`
- priority: `high`
- language: `en`

**Subject:** Threats in comments, reported twice

**Body:** A user is posting threats against my team in the comments. We reported it twice with no response. Please remove it before the situation gets worse.

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 18. `eval-0017`

- category: `account_access`
- priority: `medium`
- language: `fr`

**Subject:** Invitation jamais reçue

**Body:** J'ai invité une nouvelle collègue hier matin. Elle n'a jamais reçu le lien et son adresse n'apparaît pas dans la liste des membres en attente. Pouvez-vous vérifier ?

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 19. `eval-0047`

- category: `account_access`
- priority: `high`
- language: `en`

**Subject:** Password reset email never arrives

**Body:** I requested a reset three times and no email arrives, not even in spam. I have been unable to sign in since yesterday. Please help.

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 20. `eval-0096`

- category: `technical_issue`
- priority: `urgent`
- language: `en`

**Subject:** The whole service is down

**Body:** Since 08:00 the app returns a 503 for everyone in the company. We cannot process a single order. This is critical — please investigate now.

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 21. `eval-0060`

- category: `technical_issue`
- priority: `medium`
- language: `ar`

**Subject:** الإشعارات تجي متأخرة

**Body:** إشعارات الكوموندات الجديدة تجي متأخرة ساعتين ولا ثلاثة من نهار. توصل في الآخر، أما نخسروا برشا وقت.

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 22. `eval-0030`

- category: `feature_request`
- priority: `high`
- language: `en`

**Subject:** Barcode scanning for the warehouse app

**Body:** Our warehouse cannot start inventory on Monday without mobile barcode scanning. Everything is on paper today and the project is completely blocked.

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 23. `eval-0095`

- category: `other`
- priority: `medium`
- language: `fr`

**Subject:** Combien de temps gardez-vous les données ?

**Body:** Bonjour, combien de temps conservez-vous l'historique des demandes après la fermeture d'un compte ? Notre service juridique prépare sa politique interne.

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 24. `eval-0064`

- category: `technical_issue`
- priority: `low`
- language: `en`

**Subject:** Timezone label looks wrong

**Body:** Activity timestamps show UTC even though we are in London. Not urgent — just flagging it for a future release.

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 25. `eval-0049`

- category: `technical_issue`
- priority: `low`
- language: `fr`

**Subject:** Fenêtre de maintenance prévue ?

**Body:** Bonjour, y a-t-il une maintenance planifiée ce week-end ? Nous aimerions prévenir nos clients, c'est juste pour information.

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 26. `eval-0038`

- category: `other`
- priority: `low`
- language: `ar`

**Subject:** شكراً وسؤال سريع

**Body:** شكراً على المساعدة الأسبوع الماضي، كل شيء يعمل. سؤال فقط: هل الدعم متاح يوم السبت؟

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 27. `eval-0075`

- category: `account_access`
- priority: `low`
- language: `ar`

**Subject:** تغيير الاسم الظاهر

**Body:** مرحباً، كيف يمكنني تغيير الاسم الذي يظهر بجانب تعليقاتي؟ لم أجد الخيار في الإعدادات.

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 28. `eval-0117`

- category: `technical_issue`
- priority: `medium`
- language: `fr`

**Subject:** Le tableau de bord est très lent

**Body:** Les pages de statistiques mettent parfois plus de vingt secondes à s'ouvrir, surtout le lundi matin. Ce n'est pas bloquant mais c'est pénible pour l'équipe.

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 29. `eval-0066`

- category: `other`
- priority: `high`
- language: `ar`

**Subject:** طلب الوصول إلى بياناتي متأخر

**Body:** طلبت نسخة من كل البيانات المتعلقة بي منذ أكثر من شهر. المهلة القانونية شهر واحد ولم أتلق شيئاً. أرجو معالجة الطلب بسرعة.

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 

## 30. `eval-0056`

- category: `billing`
- priority: `urgent`
- language: `en`

**Subject:** Unauthorized charge after cancellation

**Body:** I cancelled in October, but a $199 charge appeared on my card yesterday. I never authorised it and I need the money back before the weekend.

- [ ] category agrees
- [ ] priority agrees
- [ ] language agrees

Correction (if any): 
