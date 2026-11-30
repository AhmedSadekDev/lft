# دعم رفع أكثر من صورة في الـ APIs (مفتاح `images[]`)

## الفكرة
أي endpoint كان بيستقبل صورة واحدة بمفتاح `image` بقى يقبل كمان المفتاح الجديد **`images[]`** لرفع أكثر من صورة مع بعض.

- المفتاح القديم `image` شغال زي ما هو (لا يوجد breaking change).
- الحد الأقصى **20 صورة** في الطلب الواحد.
- كل صورة: ملف multipart (`png, jpg, jpeg, webp, gif`، وكمان `pdf` في بوليصة التوصيل) أو base64. أقصى حجم 10MB.
- لو أي صورة فشلت يرجع **422** والطلب كله يتلغي (والملفات اللي اترفعت قبلها بتتمسح).
- **لا يوجد أي تغيير في الداتا بيز**: لا migrations ولا SQL. الصور بتتسجل في جدول `images` الموجود (علاقة polymorphic `imageable_type` / `imageable_id`).

### مثال (multipart)
```
POST /api/agent/...
image          = main.jpg          (اختياري)
images[]       = a.jpg
images[]       = b.jpg
```

## الـ Endpoints اللي اتعدلت

### 1) أوراق الحاوية (`Api\Agent\BookingPaperController`)
| Endpoint | الصور الإضافية بتتحط على |
|---|---|
| `save_specification_booking_yard` | ورقة النوع 0 (جواب التخصيص) |
| `save_loading_booking_container` | ورقة النوع 1 (صورة الحاوية) |
| `save_unloading_booking_sail` | ورقة النوع 2 (الحاوية مع السيل) |

الصور الإضافية بتتضاف على نفس الورقة بتاعة `image`. ولو اتبعتت `images` من غير `image` الورقة بتتعمل بيها.

### 2) بوليصة التوصيل (`Api\Agent\DeliveryPolicyController`)
- `create_delivery_policy`
- `update_delivery_policy` (الصور الجديدة بتتضاف على الموجود، ما بتستبدلش)
- `settle_delivery_policy`

كلها على `DeliveryPolicy::images()`.

### 3) الإيصالات والمصروفات
- `Api\Agent\ExpenseController`: `make_general_expenses` و`make_reservation_expenses` و`update_expense`
- `Api\Agent\CarExpenseController`: `make_car_expenses`

ملاحظات:
- الصورة الأساسية لسه في العمود `agent_expenses.image_agent_expenses` (مجلد `Admin/images/expenses`).
- الصور الإضافية بتتخزن في جدول `images` على `AgentExpense` (مجلد `storage/agent_expenses`).
- لو اتبعتت `images` من غير `image` يبقى العمود فاضي، والـ API بيرجع أول صورة من `images` في حقل `image`.
- `request_key` (منع التكرار): الـ fingerprint بيضيف `images_hash` **بس لما `images` تتبعت**، فالطلبات القديمة fingerprint بتاعها ما اتغيرش. لو الطلب اتكرر بنفس `request_key` الصور المرفوعة المكررة بتتمسح.

## التعديلات في الـ Responses (إضافات فقط)
حقل `images` (مصفوفة روابط) اتضاف بجانب `image`، ومفيش حقل اتشال أو اتغير:

| Resource / Endpoint | الحقول الجديدة |
|---|---|
| `Agent\ExpenseResource` | `images` (الأساسية + الإضافية) |
| `Agent\CarExpenseResource` | `images` |
| `Agent\DeliveryPolicyResource` / `Superagent\DeliveryPolicyResource` | `images` |
| `Agent\BookingContainerResource` | `specification_images`, `container_images`, `container_with_sail_images` |
| `Superagent\BookingContainerResource` | نفس الثلاثة + `car_images` |
| `Superagent\ContainerStageController` (تفاصيل البوليصة) | `delivery_policy.images` |
| `Superagent\AgentController` (إيصالات/أوراق الحاوية) | `images` في كل إيصال وكل ورقة |

## الداش بورد
| الصفحة | التغيير |
|---|---|
| `admin/bookings/papers` | الصورة الأساسية + thumbnails للإضافية + عدّاد |
| `admin/bookings/container_papers` | كل صور الورقة بدل أول صورة |
| `admin/bookings/container_policies` | عمود صور جديد لبوليصة التوصيل |
| `admin/agents/expenses/index` | الصورة الأساسية + كل الإضافية + عدّاد |
| `admin/bookings/booking-containers/expenses` | نفس الشيء |

الـ controllers بتعمل eager loading لـ `images` (بدون N+1).

## الملفات

### جديد
- `app/Rules/UploadedImageOrBase64.php`: rule لعناصر `images.*` (ملف أو base64، يتحقق من الامتداد والحجم).

### Service / Trait
- `app/Services/AgentImageUploadService.php`: `resolveRequestImages()` و`deleteStoredPaths()` و`MAX_MULTI_IMAGES`.
- `app/Traits/HandlesAgentImageUploads.php`: `storeMorphImagesFromRequest()`.

### Models
- `BookingPaper::images()` (morphMany مرتبة بالـ id).
- `AgentExpense::images()` و`allImageUrls()`.
- `BookingContainer::paperImageUrls($type)`.

### Requests (إضافة قواعد `images` و`images.*`)
`LoadingBookingRequest`, `unloadingBookingSailRequest`, `SpecificationBookingYardRequest`, `DeliveryPolicyRequest`, `DeliveryPolicyDetailsRequest` (settle), `CarExpenseRequest`, `ReservationExpenseRequest`. وفي `ExpenseController` و`update_delivery_policy` الـ validation inline.

### Controllers
`Api\Agent\{BookingPaper,DeliveryPolicy,Expense,CarExpense}Controller`, `Api\Superagent\{Agent,ContainerStage,DeliveryPolicy}Controller`, `Admin\{Booking,Expense}Controller` (eager loading).

### Views
الخمس صفحات الموضحة فوق.

## اللي لسه ما اتعدلش (متعمد)
- `reports/general_expenses` وفاتورة الطباعة: لسه بيعرضوا صورة واحدة.
- المحافظ (`WalletController` agent/superagent) وصورة البروفايل وأوراق Reefer: بتخزن الصورة في عمود واحد.
- `send_car_papers` و`send_notes`: كانوا بالفعل بيقبلوا `images`.

## للتجربة
1. ابعت طلب multipart فيه `images[]` متعددة على أي endpoint من اللي فوق.
2. اتأكد إن الـ response فيه `images` بكل الروابط.
3. افتح صفحة الداش بورد المقابلة واتأكد إن كل الصور ظاهرة.
4. أعد نفس طلب الإيصال بنفس `request_key` ونفس الصور: المفروض يرجع نفس الإيصال من غير صور مكررة.
5. ابعت ملف غير صورة (مثلاً `.php`) في `images[]`: المفروض يرجع 422.

> التعديلات اتفحصت syntax وتم اختبار الـ upload service والـ validation rule مباشرة. الـ endpoints نفسها محتاجة اختبار على بيئة فيها بيانات، لأن سياسة المشروع بتمنع الكتابة على الداتا بيز الشغالة.
