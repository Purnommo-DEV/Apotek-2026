# Phase 3 Enterprise Implementation

Dokumen ini menjelaskan implementasi final modul klinik dan integrasi klinik-apotek.

## Daftar Isi

- [Scope](#scope)
- [Patient Queue](#patient-queue)
- [Medical Examination](#medical-examination)
- [Medical Record](#medical-record)
- [Prescription](#prescription)
- [Examination to Prescription](#examination-to-prescription)
- [Prescription to Sale](#prescription-to-sale)
- [Clinic Reporting](#clinic-reporting)
- [Security Klinik](#security-klinik)

## Scope

Phase 3 final menghubungkan workflow klinik dengan transaksi apotek. Sistem mendukung antrian, pemeriksaan, rekam medis, resep, verifikasi apoteker, dan integrasi sale draft.

## Patient Queue

Fitur:

- Queue number per branch, dokter, shift, dan tanggal.
- Patient optional.
- Doctor optional.
- Shift session optional.
- Status waiting/called/serving/skipped/finished/cancelled.
- Call.
- Recall.
- Serve.
- Skip.
- Finish.
- Cancel/delete.
- Queue summary.

Service:

- `PatientQueueService`.

## Medical Examination

Fitur:

- Nomor pemeriksaan.
- Branch.
- Patient.
- Patient visit.
- Queue reference.
- Doctor.
- Examination date.
- Status.
- Subjective complaint.
- Disease history.
- Allergy history.
- Vital signs: blood pressure, weight, height, temperature, pulse, oxygen saturation, respiration.
- Diagnosis.
- ICD code/name.
- Treatment plan.
- Education plan.
- Medication plan.
- Control plan.
- Control date.
- Completion.

Service:

- `MedicalExaminationService`.

## Medical Record

Fitur:

- Patient summary.
- Timeline.
- Visit timeline.
- Examination timeline.
- Prescription timeline.
- Attachment timeline.
- Attachment upload.
- Attachment update.
- Attachment archive.
- Download attachment.
- Medical record audit.

Service:

- `MedicalRecordService`.
- `MedicalRecordAuditService`.

## Prescription

Fitur:

- Nomor resep.
- Branch.
- Patient.
- Patient visit.
- Doctor.
- Pharmacist.
- Medical examination reference.
- Created by.
- Verified by.
- Verification timestamp.
- Status draft/verified/cancelled.
- Item produk.
- Dose.
- Usage rule.
- Duration.
- Quantity.
- Notes.

Service:

- `PrescriptionService`.

## Examination to Prescription

Flow:

1. Pemeriksaan dibuat dan diselesaikan.
2. Dokter/admin memilih generate prescription.
3. Data pasien, dokter, branch, visit, dan examination otomatis menjadi referensi resep.
4. Item resep diinput.
5. Resep tersimpan dan siap diverifikasi.

## Prescription to Sale

Flow:

1. Resep diverifikasi apoteker.
2. POS mengambil sale draft dari resep.
3. Item resep menjadi cart item.
4. Stok divalidasi.
5. Sale dibuat.
6. Receipt dicetak.

Rules:

- Resep harus verified sebelum menjadi sale draft.
- Resep cancelled tidak boleh diproses.
- Item resep tetap menyimpan dose dan usage rule untuk kebutuhan label/receipt.

## Clinic Reporting

Data klinik tersedia melalui:

- Dashboard/analytics.
- Examination datatable.
- Prescription datatable.
- Queue summary.
- Medical record timeline.
- Report summary.

## Security Klinik

Rules:

- Rekam medis hanya untuk user berizin.
- Attachment download harus melalui controller.
- Audit rekam medis mencatat akses/perubahan penting.
- Dokter/apoteker workflow dibatasi permission.
- Data pasien tidak diekspos tanpa auth.

