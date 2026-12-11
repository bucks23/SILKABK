<template>
  <AppLayout title="Bukti Pembayaran">
    <div class="max-w-2xl space-y-5">

      <!-- Header -->
      <div class="flex items-center gap-3">
        <Link :href="route('parent.registrations')" class="p-2 rounded-lg hover:bg-gray-100 transition-colors">
          <svg class="w-5 h-5 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
          </svg>
        </Link>
        <div>
          <h2 class="text-lg font-semibold text-gray-800">Upload Bukti Pembayaran</h2>
          <p class="text-sm text-gray-500">Selesaikan pembayaran agar pendaftaran dapat diverifikasi admin</p>
        </div>
      </div>

      <!-- Ringkasan layanan yang dituju -->
      <div class="bg-white rounded-2xl border border-gray-200 p-5 space-y-4">
        <h3 class="font-semibold text-gray-800 pb-2 border-b border-gray-100">Ringkasan Pendaftaran</h3>
        <dl class="grid grid-cols-2 gap-4">
          <div>
            <dt class="text-xs font-medium text-gray-500 uppercase">Nama Anak</dt>
            <dd class="mt-0.5 text-sm text-gray-800 font-medium">{{ registration.patient?.name }}</dd>
          </div>
          <div>
            <dt class="text-xs font-medium text-gray-500 uppercase">Jenis Terapi</dt>
            <dd class="mt-0.5 text-sm text-gray-800 font-medium">{{ registration.therapy_type?.name ?? '—' }}</dd>
          </div>
          <div v-if="registration.schedule">
            <dt class="text-xs font-medium text-gray-500 uppercase">Jadwal</dt>
            <dd class="mt-0.5 text-sm text-gray-800">
              {{ formatDate(registration.schedule.schedule_date) }}<br>
              <span class="text-gray-500">{{ registration.schedule.start_time }} – {{ registration.schedule.end_time }}</span>
            </dd>
          </div>
          <div v-if="registration.schedule">
            <dt class="text-xs font-medium text-gray-500 uppercase">Tenaga Profesional</dt>
            <dd class="mt-0.5 text-sm text-gray-800">{{ getProfessional(registration.schedule) }}</dd>
          </div>
          <div>
            <dt class="text-xs font-medium text-gray-500 uppercase">Tarif</dt>
            <dd class="mt-0.5 text-sm text-gray-800">
              {{ formatRupiah(registration.therapy_type?.price_per_hour) }} / jam × {{ registration.duration_hours }} jam
            </dd>
          </div>
          <div>
            <dt class="text-xs font-medium text-gray-500 uppercase">Total Tagihan</dt>
            <dd class="mt-0.5 text-lg font-bold text-blue-700">{{ formatRupiah(totalCost) }}</dd>
          </div>
        </dl>
      </div>

      <!-- Rekening tujuan -->
      <div class="bg-blue-50 border border-blue-200 rounded-2xl p-5 text-sm text-blue-900 space-y-1">
        <p class="font-semibold">Transfer ke rekening berikut:</p>
        <p>{{ bankAccount.bank_name }} — <span class="font-mono font-semibold">{{ bankAccount.account_number }}</span></p>
        <p>a.n. {{ bankAccount.account_name }}</p>
        <p class="text-xs text-blue-700 pt-1">Mohon transfer sesuai total tagihan, lalu unggah foto/screenshot bukti transfer di bawah.</p>
      </div>

      <!-- Bukti yang sudah diunggah -->
      <div v-if="registration.has_payment_proof"
        class="bg-green-50 border border-green-200 rounded-2xl p-4 text-sm text-green-800 flex items-center justify-between gap-3">
        <span>
          Bukti pembayaran sudah diunggah pada {{ formatDateTime(registration.payment_proof_uploaded_at) }}.
          Anda dapat mengunggah ulang jika ada kesalahan.
        </span>
        <a :href="route('registrations.payment-proof', registration.id)" target="_blank"
          class="flex-shrink-0 text-xs font-medium underline hover:text-green-900">Lihat</a>
      </div>

      <div v-if="registration.status === 'rejected'"
        class="bg-red-50 border border-red-200 rounded-2xl p-4 text-sm text-red-700">
        Pendaftaran ini ditolak, sehingga bukti pembayaran tidak dapat diunggah.
      </div>

      <!-- Form upload -->
      <form v-else @submit.prevent="submit" class="bg-white rounded-2xl border border-gray-200 p-5 space-y-4">
        <h3 class="font-semibold text-gray-800 pb-2 border-b border-gray-100">Form Bukti Pembayaran</h3>

        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1.5">Nama Pengirim / Pemilik Rekening <span class="text-red-500">*</span></label>
          <input v-model="form.payment_sender_name" type="text" maxlength="100"
            class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
            placeholder="Nama sesuai rekening pengirim" />
          <p v-if="form.errors.payment_sender_name" class="mt-1 text-xs text-red-600">{{ form.errors.payment_sender_name }}</p>
        </div>

        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1.5">Nominal Transfer (Rp) <span class="text-red-500">*</span></label>
          <input v-model="form.payment_amount" type="number" min="1" step="1"
            class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" />
          <p v-if="amountMismatch" class="mt-1 text-xs text-amber-600">
            Nominal berbeda dari total tagihan ({{ formatRupiah(totalCost) }}).
          </p>
          <p v-if="form.errors.payment_amount" class="mt-1 text-xs text-red-600">{{ form.errors.payment_amount }}</p>
        </div>

        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1.5">File Bukti Pembayaran <span class="text-red-500">*</span></label>
          <input type="file" accept="image/jpeg,image/png,image/webp,application/pdf" @change="onFile"
            class="block w-full text-sm text-gray-600 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-sm file:font-medium file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100" />
          <p class="mt-1 text-xs text-gray-400">Format JPG, PNG, WEBP, atau PDF. Maksimal 2 MB.</p>
          <p v-if="form.errors.payment_proof" class="mt-1 text-xs text-red-600">{{ form.errors.payment_proof }}</p>

          <img v-if="previewUrl" :src="previewUrl" alt="Pratinjau bukti pembayaran"
            class="mt-3 max-h-72 rounded-xl border border-gray-200 object-contain" />
          <p v-else-if="form.payment_proof" class="mt-3 text-sm text-gray-600">📄 {{ form.payment_proof.name }}</p>
        </div>

        <div class="flex justify-end gap-3 pt-2">
          <Link :href="route('parent.registrations')"
            class="px-4 py-2 text-sm text-gray-600 border border-gray-300 rounded-xl hover:bg-gray-50">
            Nanti Saja
          </Link>
          <button type="submit" :disabled="form.processing"
            class="px-4 py-2 text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 disabled:opacity-60 rounded-xl">
            {{ form.processing ? 'Mengunggah...' : 'Kirim Bukti Pembayaran' }}
          </button>
        </div>
      </form>
    </div>
  </AppLayout>
</template>

<script setup>
import { computed, onBeforeUnmount, ref } from 'vue'
import { Link, useForm } from '@inertiajs/vue3'
import AppLayout from '@/layouts/AppLayout.vue'

const props = defineProps({
  registration: { type: Object, required: true },
  totalCost:    { type: Number, default: 0 },
  bankAccount:  { type: Object, default: () => ({}) },
})

const form = useForm({
  payment_sender_name: props.registration.payment_sender_name ?? '',
  payment_amount:      props.registration.payment_amount ? Number(props.registration.payment_amount) : Math.round(props.totalCost),
  payment_proof:       null,
})

const previewUrl = ref(null)

function onFile(e) {
  const file = e.target.files?.[0] ?? null
  form.payment_proof = file
  if (previewUrl.value) URL.revokeObjectURL(previewUrl.value)
  previewUrl.value = file && file.type.startsWith('image/') ? URL.createObjectURL(file) : null
}

onBeforeUnmount(() => { if (previewUrl.value) URL.revokeObjectURL(previewUrl.value) })

const amountMismatch = computed(() =>
  props.totalCost > 0 && form.payment_amount && Number(form.payment_amount) !== Math.round(props.totalCost)
)

function submit() {
  form.post(route('parent.registrations.payment.store', props.registration.id), {
    forceFormData: true,
  })
}

function getProfessional(s) {
  if (!s) return '—'
  if (s.therapist)    return s.therapist.name
  if (s.doctor)       return 'Dr. ' + s.doctor.name
  if (s.psychologist) return 'Psi. ' + s.psychologist.nama
  return '—'
}

function formatRupiah(val) {
  return 'Rp ' + Number(val ?? 0).toLocaleString('id-ID')
}

function formatDate(val) {
  if (!val) return '—'
  return new Date(val).toLocaleDateString('id-ID', { day: '2-digit', month: 'long', year: 'numeric' })
}

function formatDateTime(val) {
  if (!val) return '—'
  return new Date(val).toLocaleString('id-ID', { day: '2-digit', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' })
}
</script>
