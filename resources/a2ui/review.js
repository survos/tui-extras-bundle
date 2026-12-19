import { Application, Controller } from './stimulus.js'

class ReviewController extends Controller {
  static targets = ['form', 'error', 'question', 'receipt', 'status']

  connect() {
    this.formTarget.querySelector('button[type=submit]').disabled = false
  }

  solo({ target }) {
    for (const player of this.element.querySelectorAll('audio')) {
      if (player !== target) player.pause()
    }
  }

  validate({ target }) {
    const length = new TextEncoder().encode(target.value).length
    target.setCustomValidity(
      !target.value.trim()
        ? 'Enter a response.'
        : length > 512
          ? 'Shorten this response to 512 bytes or fewer.'
          : '',
    )
  }

  submit(event) {
    event.preventDefault()
    const values = new FormData(this.formTarget)
    const model = Object.create(null)
    for (const field of this.formTarget.querySelectorAll('fieldset')) {
      const key = field.dataset.field
      model[key] = field.querySelector('.text')
        ? values.get(key)
        : values.getAll(key)
    }
    this.send('submit', model)
  }

  cancel() {
    this.send('cancel', null)
  }

  async send(action, model) {
    if (this.busy) return
    this.busy = true
    this.errorTarget.textContent = ''
    this.formTarget.inert = true
    try {
      const response = await fetch(action, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(model),
        credentials: 'omit',
        redirect: 'error',
      })
      if (response.status === 422) {
        this.errorTarget.textContent =
          'Check your selections and remove any special control characters.'
        return
      }
      if (response.status !== 204) throw new Error()
      this.solo({})
      this.questionTarget.remove()
      this.statusTarget.textContent =
        action === 'submit' ? 'Response sent' : 'Review cancelled'
      this.receiptTarget.hidden = false
      this.receiptTarget.focus()
    } catch {
      this.errorTarget.textContent =
        'Could not confirm delivery. Check whether the local session is still running.'
    } finally {
      if (this.hasFormTarget) this.formTarget.inert = false
      this.busy = false
    }
  }
}

Application.start().register('review', ReviewController)
