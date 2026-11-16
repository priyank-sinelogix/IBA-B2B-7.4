@extends('site.layouts.app')
@section('title', 'Contact')
@section('full_title', 'Contact Sewgo | Garment Manufacturing Enquiries')
@section('meta_description', 'Contact Sewgo for sampling, custom garment manufacturing, private label production and Just-in-Time manufacturing enquiries.')

@push('page-styles')
<link rel="stylesheet" href="{{ asset('css/site/contact.css') }}">
@endpush

@section('content')
<section class="wrap contact-hero">
    <div class="contact-hero-inner">
        <div class="eyebrow" style="text-align:center;">Get In Touch</div>
        <h1>Start Manufacturing with Sewgo</h1>
        <p>Have a question about JIT manufacturing, pricing, or partnering with Sewgo? Fill out the form below and our team will get back to you within 24 hours.</p>
        <div class="contact-hero-stats">
            <div class="chs-item"><i class="far fa-clock"></i><span>24H Response Time</span></div>
            <div class="chs-item"><i class="fas fa-users"></i><span>20,000+ Prints Available</span></div>
            <div class="chs-item"><i class="fas fa-globe"></i><span>Support in 40+ Countries</span></div>
        </div>
    </div>
</section>

<div class="wrap" style="padding:6px 0 0;">
    <p style="max-width:760px; margin:0 auto; text-align:center; color:var(--muted); font-size:1.05rem;">Tell us about your product, expected volumes, fabrics, prints and manufacturing requirements. Our team will review the details and help determine the appropriate development and production process.</p>
</div>

<div class="wrap section">
    <div class="contact-row">
        <div class="contact-info">
            <div class="eyebrow" style="color:#6fe0c0;">Contact Us</div>
            <h2>We'd Love to Hear From You</h2>
            <p>Reach out directly or fill the form — whichever works best for you.</p>
            <ul class="contact-info-list">
                <li><i class="fas fa-location-dot"></i><div><strong>India</strong><span>Noida, Uttar Pradesh</span></div></li>
                <li><i class="fas fa-location-dot"></i><div><strong>USA</strong><span>Cheyenne, Wyoming</span></div></li>
                <li><i class="fas fa-location-dot"></i><div><strong>Canada</strong><span>Toronto, Ontario</span></div></li>
                <li><i class="far fa-envelope"></i><div><strong>Email</strong><span>hello@sewgo.io</span></div></li>
                <li><i class="fas fa-phone"></i><div><strong>Phone</strong><span>+91 95825 57282</span></div></li>
                <li><i class="fas fa-globe"></i><div><strong>Website</strong><span>www.sewgo.io</span></div></li>
            </ul>
            <div class="contact-info-divider"></div>
            <div class="contact-info-social">
                <span>Follow Us</span>
                <div class="footer-social">
                    <a href="#"><i class="fab fa-linkedin-in"></i></a>
                    <a href="#"><i class="fab fa-instagram"></i></a>
                    <a href="#"><i class="fab fa-youtube"></i></a>
                </div>
            </div>
            <p style="color:#8fa0b3; font-size:.78rem; margin:20px 0 0;">Powered by IBA Crafts</p>
        </div>

        <div class="contact-form-card">
            <h3>Send Us a Message</h3>
            <p class="contact-form-sub">Fill in your details and our team will reach out shortly.</p>
            @if (session('success'))
                <div class="alert-success"><i class="fas fa-circle-check"></i> {{ session('success') }}</div>
                @push('page-scripts')
                <script>
                    // Fires once, only on the redirect-back after a real successful
                    // POST /contact — never on a plain page load/refresh.
                    if (typeof gtag === 'function') {
                        gtag('event', 'generate_lead', { form_name: 'contact_form' });
                    }
                </script>
                @endpush
            @endif
            <form method="POST" action="{{ url('/contact') }}" id="contactForm">
                @csrf
                <div class="form-row">
                    <div class="field"><label>First Name</label><input type="text" name="first_name" value="{{ old('first_name') }}" required></div>
                    <div class="field"><label>Last Name</label><input type="text" name="last_name" value="{{ old('last_name') }}" required></div>
                </div>
                <div class="field"><label>Work Email</label><input type="email" name="work_email" value="{{ old('work_email') }}" required></div>
                <div class="form-row">
                    <div class="field" style="flex:2;"><label>Phone</label><input type="tel" name="phone" value="{{ old('phone') }}"></div>
                    <div class="field" style="flex:1;"><label>Ext</label><input type="text" name="ext" value="{{ old('ext') }}"></div>
                </div>
                <div class="form-row">
                    <div class="field"><label>Company</label><input type="text" name="company" value="{{ old('company') }}" required></div>
                    <div class="field"><label>Website URL</label><input type="url" name="website" value="{{ old('website') }}" placeholder="https://"></div>
                </div>
                <div class="field">
                    <label>Company Size</label>
                    <select name="company_size">
                        <option value="">Select</option>
                        <option value="2-5">2 – 5</option>
                        <option value="6-10">6 – 10</option>
                        <option value="11-50">11 – 50</option>
                        <option value="51+">51+</option>
                    </select>
                </div>
                <div class="field"><label>Tell us about your needs</label><textarea name="message" rows="4" placeholder="Share a bit about your brand and what you're looking for...">{{ old('message') }}</textarea></div>
                <div class="field">
                    <label>How did you hear about us?</label>
                    <select name="learned_from">
                        <option value="">Select</option>
                        <option>Google Search</option>
                        <option>Social Media</option>
                        <option>Referral</option>
                        <option>Event / Trade Show</option>
                        <option>Other</option>
                    </select>
                </div>
                {{-- Honeypot: invisible to people, bots fill it. See SiteController::submitContact. --}}
                <div class="field-hp" aria-hidden="true">
                    <label>Leave this field empty</label>
                    <input type="text" name="contact_hp" value="" tabindex="-1" autocomplete="off">
                </div>
                @if (config('services.recaptcha.site_key'))
                    <div class="field">
                        <div class="g-recaptcha" data-sitekey="{{ config('services.recaptcha.site_key') }}"></div>
                        <div class="alert-error" id="captchaError" style="margin-top:10px; {{ $errors->has('captcha') ? '' : 'display:none;' }}">
                            <i class="fas fa-circle-exclamation"></i> <span>{{ $errors->first('captcha') ?: 'Please tick "I\'m not a robot" before submitting.' }}</span>
                        </div>
                    </div>
                @endif
                <div class="contact-form-actions">
                    <button type="submit" class="btn btn-teal"><i class="fas fa-paper-plane"></i> Submit</button>
                    <a href="https://calendar.app.google/qgyUmtXeovdwHFUB6" class="btn btn-outline-navy"><i class="far fa-calendar"></i> Book a Meeting</a>
                
                    
                    
                </div>
                <div class="contact-form-actions">
                    <p>We keep any info you share with us private and confidential. For more on how we process and protect data, please review IBA Crafts's <a href="{{ url('/privacy-policy') }}" style="color:var(--teal-dark); font-weight:700;">Privacy Policy</a>.</p>
                </div>
            </form>
        </div>
    </div>
</div>

@push('page-scripts')
@if (config('services.recaptcha.site_key'))
<script src="https://www.google.com/recaptcha/api.js" async defer></script>
@endif
<script>
    // Prevents a double-click (or double-tap) from firing two POSTs while the
    // form is submitting — the cause of clients getting duplicate emails.
    document.getElementById('contactForm').addEventListener('submit', function (e) {
        // Catch an un-ticked captcha client-side so the visitor doesn't lose a round trip.
        if (typeof grecaptcha !== 'undefined' && document.querySelector('.g-recaptcha') && !grecaptcha.getResponse()) {
            e.preventDefault();
            var err = document.getElementById('captchaError');
            if (err) { err.style.display = 'flex'; }
            return;
        }
        var btn = this.querySelector('button[type=submit]');
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';
        }
    });
</script>
@endpush
@endsection
