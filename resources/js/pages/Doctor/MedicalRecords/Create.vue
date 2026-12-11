<template>
  <AppLayout title="Input Rekam Medis Baru">
    <div class="max-w-2xl space-y-5">

      <!-- Header -->
      <div class="flex items-center gap-3">
        <Link :href="route('doctor.medical-records')" class="p-2 rounded-lg hover:bg-gray-100 transition-colors">
          <svg class="w-5 h-5 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
          </svg>
        </Link>
        <div>
          <h2 class="text-lg font-semibold text-gray-800">Input Rekam Medis Baru</h2>
          <p class="text-sm text-gray-500">Isi data pemeriksaan pasien</p>
        </div>
      </div>

      <form @submit.prevent="submit" class="space-y-5">

        <!-- Informasi Dasar -->
        <div class="bg-white rounded-2xl border border-gray-200 p-6 space-y-5">
          <h3 class="font-semibold text-gray-800 pb-3 border-b border-gray-100">Informasi Pemeriksaan</h3>

          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1.5">Pasien <span class="text-red-500">*</span></label>
            <select v-model="form.patient_id"
              class="w-full px-3 py-2 border rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
              :class="form.errors.patient_id ? 'border-red-400' : 'border-gray-300'">
              <option value="">-- Pilih Pasien --</option>
              <option v-for="p in patients" :key="p.id" :value="p.id">
                {{ p.name }} ({{ p.medical_record_number }})
              </option>
            </select>
            <p v-if="form.errors.patient_id" class="mt-1 text-xs text-red-500">{{ form.errors.patient_id }}</p>
          </div>

          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1.5">Tanggal Kunjungan <span class="text-red-500">*</span></label>
            <input type="date" v-model="form.visit_date"
              class="w-full px-3 py-2 border rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
              :class="form.errors.visit_date ? 'border-red-400' : 'border-gray-300'" />
            <p v-if="form.errors.visit_date" class="mt-1 text-xs text-red-500">{{ form.errors.visit_date }}</p>
          </div>

          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1.5">Keluhan Utama <span class="text-red-500">*</span></label>
            <textarea v-model="form.chief_complaint" rows="3"
              class="w-full px-3 py-2 border rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
              :class="form.errors.chief_complaint ? 'border-red-400' : 'border-gray-300'"
              placeholder="Keluhan utama yang disampaikan pasien/wali..."/>
            <p v-if="form.errors.chief_complaint" class="mt-1 text-xs text-red-500">{{ form.errors.chief_complaint }}</p>
          </div>

          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1.5">
              Pemeriksaan Fisik <span class="text-gray-400 font-normal">(opsional)</span>
            </label>
            <textarea v-model="form.physical_examination" rows="3"
              class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
              placeholder="Hasil pemeriksaan fisik..."/>
          </div>

          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1.5">Diagnosis <span class="text-red-500">*</span></label>
            <textarea v-model="form.diagnosis" rows="3"
              class="w-full px-3 py-2 border rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
              :class="form.errors.diagnosis ? 'border-red-400' : 'border-gray-300'"
              placeholder="Diagnosis klinis..."/>
            <p v-if="form.errors.diagnosis" class="mt-1 text-xs text-red-500">{{ form.errors.diagnosis }}</p>
          </div>

          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1.5">
              Kode ICD-10 <span class="text-gray-400 font-normal">(opsional)</span>
            </label>
            <input type="text" v-model="form.icd_code"
              class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
              placeholder="mis. F84.0" />
          </div>

          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1.5">
              Rencana Tatalaksana <span class="text-gray-400 font-normal">(opsional)</span>
            </label>
            <textarea v-model="form.treatment_plan" rows="3"
              class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
              placeholder="Rencana penanganan dan tindak lanjut..."/>
          </div>

          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1.5">
              Catatan Tambahan <span class="text-gray-400 font-normal">(opsional)</span>
            </label>
            <textarea v-model="form.notes" rows="2"
              class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
              placeholder="Catatan lain yang relevan..."/>
          </div>
        </div>

        <!-- Evaluasi Perkembangan Anak -->
        <KpspSection ref="kpspRef" />

        <!-- Actions -->
        <div class="flex items-center justify-end gap-3">
          <Link :href="route('doctor.medical-records')"
            class="px-4 py-2 text-sm text-gray-600 border border-gray-300 rounded-xl hover:bg-gray-50 transition-colors">
            Batal
          </Link>
          <button type="submit" :disabled="form.processing"
            class="px-4 py-2 text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 rounded-xl transition-colors disabled:opacity-50">
            {{ form.processing ? 'Menyimpan...' : 'Simpan Rekam Medis' }}
          </button>
        </div>
      </form>

    </div>
  </AppLayout>
</template>

<script setup>
import { ref } from 'vue'
import { Link, useForm } from '@inertiajs/vue3'
import AppLayout from '@/layouts/AppLayout.vue'
import KpspSection from '@/components/KpspSection.vue'

defineProps({
  patients: { type: Array, default: () => [] },
})

const kpspRef = ref(null)

const form = useForm({
  patient_id:           '',
  visit_date:           new Date().toISOString().slice(0, 10),
  chief_complaint:      '',
  physical_examination: '',
  diagnosis:            '',
  icd_code:             '',
  treatment_plan:       '',
  kpsp_result:          null,
  notes:                '',
})

function submit() {
  form.kpsp_result = kpspRef.value?.build() ?? null
  form.post(route('doctor.medical-records.store'))
}
</script>
