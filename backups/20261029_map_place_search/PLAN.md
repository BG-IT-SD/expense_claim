# แผน: ค้นหาสถานที่จาก map_places ก่อนเรียก provider แผนที่

วันที่จัดทำ: 29 ตุลาคม 2026

## เป้าหมาย

ให้หน้าเคลมค้นหาสถานที่จากข้อมูลภายในก่อนทั้ง Google และ Open provider เมื่อผู้ใช้เลือกผลภายในให้ใช้ชื่อและพิกัดนั้นคำนวณเส้นทางโดยตรง หากไม่พบและผู้ใช้เลือกค้นต่อ จึงเปิด autocomplete ของ provider ที่เลือก

## ขอบเขตไฟล์

- เพิ่ม app/Http/Controllers/MapPlaceController.php สำหรับ endpoint ค้นหาสถานที่
- เพิ่ม config/map_places.php เพื่ออนุญาตเฉพาะค่า source ที่ตรวจและอนุมัติแล้ว โดยค่าเริ่มต้นไม่เปิดใช้ source ใด
- เพิ่ม MAP_PLACES_SEARCHABLE_SOURCES ใน .env.example โดยปล่อยค่าว่างไว้จนกว่าจะตรวจ provenance เสร็จ
- แก้ routes/web.php เพิ่ม route ในกลุ่ม auth ที่มีอยู่
- แก้ resources/views/front/expenses/expenset1.blade.php เพิ่มพื้นที่คำแนะนำใต้ช่องต้นทางและปลายทางสำหรับทั้งสอง provider พร้อมส่ง URL ของ endpoint ให้สคริปต์
- แก้ storage/app/private/js/expense/gmap-google.js ให้ค้นระบบก่อน สร้าง Google Autocomplete เมื่อผู้ใช้กดค้นต่อ และส่งพิกัดที่เลือกเข้า Directions
- แก้ storage/app/private/js/expense/gmap.js ให้ค้นระบบก่อน เปิด autocomplete ของ Open provider เมื่อผู้ใช้กดค้นต่อ และส่งพิกัดที่เลือกเข้า Directions ของ OpenRouteService
- เปลี่ยน cache-bust version ของสคริปต์ provider ทั้งสองใน expenses/index.blade.php และ techclaim/create.blade.php โดยคงการเลือก provider เดิม
- ไม่แก้ app/Http/Controllers/Front/ExpenseController.php เพราะปัจจุบันบันทึกชื่อและพิกัดแล้ว
- ไม่แก้ logic เลือก provider ใน index.blade.php หรือ techclaim/create.blade.php
- ไม่แก้ app/Models/MapPlace.php หรือ schema ในงานนี้; ไฟล์ model ปัจจุบันเป็น untracked และจะคงไว้ตามเดิม

## ลำดับดำเนินงาน

1. ตรวจที่มาของ 498 แถวใน map_places จาก source และขั้นตอนนำเข้าจาก Expense ให้แน่ใจว่าชื่อและพิกัดเป็นข้อมูลที่ผู้ใช้ให้ไว้โดยตรง ไม่ได้คัดลอกจากผล Places API หรือ Google Autocomplete หากแยกที่มาไม่ได้ ให้งดแสดงแถวนั้นจนกว่าจะยืนยันสิทธิ์การใช้ได้
2. เพิ่ม endpoint แบบ GET ที่ตรวจคำค้น, จำกัดความยาว/จำนวนผล, ใช้เฉพาะ is_active = 1 และ source ที่อยู่ใน MAP_PLACES_SEARCHABLE_SOURCES, ค้นจาก normalized_name และคืนเฉพาะชื่อกับ latitude/longitude ที่จำเป็น
3. เพิ่มพื้นที่แสดงผลใต้ช่องต้นทางและปลายทางทั้งสอง provider; แสดงสถานะกำลังค้นหา/ไม่พบ และปุ่มให้ผู้ใช้เลือกค้นต่อด้วย provider ที่เลือก
4. ปรับ Google และ Open scripts ให้ debounce การค้นในระบบก่อน เมื่อผู้ใช้เลือกผลภายใน ให้เติมช่องชื่อและ hidden fields; เปิด autocomplete ของ provider เมื่อผู้ใช้กดค้นต่อ
5. คำนวณเส้นทางด้วยพิกัดของผลภายในเมื่อมีพิกัด และใช้ผลจาก provider ที่ผู้ใช้เลือกสำหรับ fallback; ล้างพิกัด/ผลที่เลือกเดิมเมื่อผู้ใช้แก้ข้อความ
6. ตรวจการไหลของทั้งต้นทางและปลายทางบน provider ทั้งสอง และคงการเลือก provider เดิม

## ข้อกำหนด Google Places ที่ต้องคุม

เอกสาร Google ระบุว่าเนื้อหา Places API ห้าม pre-fetch, cache หรือเก็บ เว้นแต่ข้อยกเว้นที่ระบุ โดย Place ID ได้รับยกเว้นจากข้อจำกัดการ cache ส่วนข้อยกเว้น Autocomplete สำหรับที่อยู่ใช้ได้เฉพาะที่อยู่ถนนซึ่งผู้ใช้เลือกและสามารถให้ได้อย่างถูกต้องเอง โดยใช้กับธุรกรรมนั้นเท่านั้น ไม่ครอบคลุมรายการคำแนะนำหรือสถานที่ประเภท POI ดังนั้นการที่ข้อมูล 498 แถวมาจาก Expense อย่างเดียวไม่ยืนยันว่าเก็บชื่อและพิกัดไว้ทำคำแนะนำซ้ำได้ ต้องตรวจ lineage ก่อนเปิดใช้งาน

อ้างอิง: https://developers.google.com/maps/documentation/places/web-service/policies

## เกณฑ์ตรวจรับ

- คำค้นคืนเฉพาะแถว active และแสดงชื่อพร้อมพิกัดที่ถูกต้อง
- การเลือกผลภายในเติมชื่อและพิกัด และ Directions ใช้พิกัดนั้นโดยไม่ geocode ชื่อซ้ำ
- เมื่อไม่มีผล ผู้ใช้เลือกค้นต่อได้ แล้ว Google Autocomplete จึงเริ่มทำงาน
- การแก้ข้อความหลังเลือกผลล้างพิกัดเก่า
- provider Open ใช้ endpoint ค้นในระบบเดียวกัน จากนั้น fallback ไป autocomplete ของ Open provider ที่ผู้ใช้เลือก
- ยืนยัน provenance ของชุดข้อมูลก่อนเปิดค้นจาก 498 แถว
- ค่า MAP_PLACES_SEARCHABLE_SOURCES ว่างไว้จนกว่าจะอนุมัติ source ที่ตรวจสอบแล้ว
