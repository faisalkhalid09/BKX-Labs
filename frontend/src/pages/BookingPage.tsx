import React, { useState, useEffect } from 'react';
import { useNavigate } from 'react-router-dom';
import TurnstileWidget from '../components/ui/TurnstileWidget';
import './BookingPage.css';

interface Slot {
  start: string;
  end: string;
  time_label: string;
  booked?: boolean;
}

interface SlotsResponse {
  slots: Record<string, Slot[]>;
  timezone: string;
}

const COMMON_TIMEZONES = [
  { value: 'America/New_York', label: 'Eastern Time (US & Canada)' },
  { value: 'America/Chicago', label: 'Central Time (US & Canada)' },
  { value: 'America/Denver', label: 'Mountain Time (US & Canada)' },
  { value: 'America/Los_Angeles', label: 'Pacific Time (US & Canada)' },
  { value: 'Europe/London', label: 'London (GMT / BST)' },
  { value: 'Europe/Berlin', label: 'Central Europe (CET / CEST)' },
  { value: 'Asia/Dubai', label: 'Dubai (GST)' },
  { value: 'Asia/Karachi', label: 'Pakistan (PKT)' },
  { value: 'Asia/Singapore', label: 'Singapore (SGT)' },
  { value: 'Australia/Sydney', label: 'Sydney (AEST / AEDT)' },
  { value: 'UTC', label: 'UTC' },
];

const BookingPage: React.FC = () => {
  const navigate = useNavigate();
  const [slotsData, setSlotsData] = useState<Record<string, Slot[]>>({});
  const [selectedDate, setSelectedDate] = useState<string>('');
  const [selectedSlot, setSelectedSlot] = useState<Slot | null>(null);
  const [loading, setLoading] = useState(true);
  const [submitting, setSubmitting] = useState(false);
  const [submitError, setSubmitError] = useState<string>('');
  const [slotsError, setSlotsError] = useState<string>('');
  const [verificationError, setVerificationError] = useState<string>('');
  const [verificationMessage, setVerificationMessage] = useState<string>('');
  const [verificationCode, setVerificationCode] = useState<string>('');
  const [codeSending, setCodeSending] = useState(false);
  const [codeVerifying, setCodeVerifying] = useState(false);
  const [emailVerified, setEmailVerified] = useState(false);
  const [codeSent, setCodeSent] = useState(false);
  const [resendCooldown, setResendCooldown] = useState(0);
  const [timezone, setTimezone] = useState<string>('Asia/Karachi');
  const [detectedTimezone, setDetectedTimezone] = useState<string>('');
  const [turnstileToken, setTurnstileToken] = useState<string>('');
  const [turnstileKey, setTurnstileKey] = useState(0);
  const [formData, setFormData] = useState({
    first_name: '',
    last_name: '',
    email: '',
    website_url: '',
    codebase_state: '',
  });

  useEffect(() => {
    let initialTz = 'Asia/Karachi';
    try {
      const localTz = Intl.DateTimeFormat().resolvedOptions().timeZone;
      if (localTz) {
        setDetectedTimezone(localTz);
        initialTz = localTz;
      }
    } catch {
      // Fallback to Asia/Karachi
    }
    setTimezone(initialTz);
    fetchSlots(initialTz);
  }, []);

  useEffect(() => {
    if (resendCooldown <= 0) return;
    const timer = window.setTimeout(() => setResendCooldown((c) => c - 1), 1000);
    return () => window.clearTimeout(timer);
  }, [resendCooldown]);

  const fetchSlots = async (tz = timezone) => {
    setSlotsError('');
    try {
      const response = await fetch(`/api/booking/slots?timezone=${encodeURIComponent(tz || 'Asia/Karachi')}`);
      const result = await response.json().catch(() => ({} as any));

      if (!response.ok) {
        throw new Error(result.message || 'Unable to load time slots right now. Please refresh or contact support.');
      }

      const data: SlotsResponse = result;
      setSlotsData(data.slots);
      setTimezone(data.timezone || '');
      
      const dates = Object.keys(data.slots);
      if (dates.length > 0) {
        setSelectedDate(dates[0]);
      }
      setLoading(false);
    } catch (error: any) {
      console.error('Error fetching slots:', error);
      setSlotsError(error?.message || 'Unable to load available slots right now. Please try again in a few minutes.');
      setLoading(false);
    }
  };

  const handleBooking = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedSlot || !emailVerified) return;

    setSubmitError('');
    setSubmitting(true);
    try {
      const response = await fetch('/api/booking/create', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        credentials: 'include',
        body: JSON.stringify({
          ...formData,
          start_time: selectedSlot.start,
        }),
      });

      let result: { status?: string; message?: string; error?: string; success_token?: string } = {};
      const responseType = response.headers.get('content-type') || '';
      if (responseType.includes('application/json')) {
        result = await response.json();
      }

      if (response.ok && result.status === 'success' && result.success_token) {
        navigate(`/appointment-success?token=${encodeURIComponent(result.success_token)}`);
      } else {
        setSubmitError(result.message || 'Booking could not be completed right now. Please try again or contact us directly.');
      }
    } catch (error) {
      console.error('Error creating booking:', error);
      setSubmitError('Network error while booking. Please check your connection and try again.');
    } finally {
      setSubmitting(false);
    }
  };

  const sendVerificationCode = async () => {
    if (!formData.email) {
      setVerificationError('Enter your email first.');
      return;
    }

    if (!turnstileToken) {
      setVerificationError('Please complete the CAPTCHA to prove you are human.');
      return;
    }

    setVerificationError('');
    setVerificationMessage('');
    setCodeSending(true);

    try {
      const response = await fetch('/api/booking/email/send-code', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        credentials: 'include',
        body: JSON.stringify({ 
          email: formData.email,
          cf_turnstile_token: turnstileToken
        }),
      });

      const result: { status?: string; message?: string } = await response.json().catch(() => ({}));

      if (!response.ok || result.status !== 'success') {
        const fallback = response.status === 429
          ? 'Too many requests. Please wait a few minutes before trying again.'
          : `Could not send code (HTTP ${response.status}). Try again.`;
        setVerificationError(result.message || fallback);
        return;
      }

      setCodeSent(true);
      setResendCooldown(60);
      setVerificationMessage('Verification code sent. Please check your inbox.');
    } catch {
      setVerificationError('Network error while sending code. Please try again.');
    } finally {
      setCodeSending(false);
      // Turnstile tokens are single-use: remount the widget for a fresh token
      setTurnstileToken('');
      setTurnstileKey((k) => k + 1);
    }
  };

  const verifyCode = async () => {
    if (!verificationCode || verificationCode.length !== 6) {
      setVerificationError('Enter the 6-digit code sent to your email.');
      return;
    }

    setVerificationError('');
    setVerificationMessage('');
    setCodeVerifying(true);

    try {
      const response = await fetch('/api/booking/email/verify-code', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        credentials: 'include',
        body: JSON.stringify({ email: formData.email, code: verificationCode }),
      });

      const result: { status?: string; message?: string } = await response.json().catch(() => ({}));

      if (!response.ok || result.status !== 'success') {
        const fallback = response.status === 429
          ? 'Too many attempts. Please wait a few minutes before trying again.'
          : `Invalid code (HTTP ${response.status}). Please try again.`;
        setVerificationError(result.message || fallback);
        return;
      }

      setEmailVerified(true);
      setCodeSent(false);
      setVerificationCode('');
      setVerificationMessage('Email verified. You can proceed to booking.');
    } catch {
      setVerificationError('Network error while verifying code. Please try again.');
    } finally {
      setCodeVerifying(false);
    }
  };

  if (loading) {
    return (
      <div id="bkx-booking-portal" className="booking-page">
        <div className="booking-loader">
          <div className="loader-card">
            <div className="spinner"></div>
            <p className="loader-title">Checking availability...</p>
            <p className="loader-subtitle">Fetching open slots...</p>
          </div>
        </div>
      </div>
    );
  }

  const availableDates = Object.keys(slotsData);
  const selectedDateLabel = selectedDate
    ? new Date(selectedDate).toLocaleDateString('en-US', {
        weekday: 'long',
        month: 'long',
        day: 'numeric',
      })
    : 'Choose a date to begin';
  const selectedTimeLabel = selectedSlot ? selectedSlot.time_label : 'Select a time slot';

  return (
    <div id="bkx-booking-portal" className="booking-page">
      <div className="booking-container">
        <div className="booking-header">
          <h1>Schedule a Strategy Session</h1>
          <p>Pick a time that works for you and confirm your details. A Google Meet link is shared automatically after booking.</p>
        </div>

        {submitError ? (
          <div className="booking-alert error" role="alert">
            <strong>Booking failed.</strong> {submitError}
          </div>
        ) : null}

        {slotsError ? (
          <div className="booking-alert error" role="alert">
            <strong>Availability error.</strong> {slotsError}
          </div>
        ) : null}

        <div className="booking-layout">
          <aside className="booking-summary">
            <div className="summary-card">
              <h2>Your Session</h2>
              <ul className="summary-steps">
                <li className={selectedDate ? 'done' : 'active'}>1. Choose date</li>
                <li className={selectedSlot ? 'done' : ''}>2. Select time</li>
                <li className={selectedSlot ? 'active' : ''}>3. Confirm details</li>
              </ul>

              <div className="summary-details">
                <div className="summary-row">
                  <span>Date</span>
                  <strong>{selectedDateLabel}</strong>
                </div>
                <div className="summary-row">
                  <span>Time</span>
                  <strong>{selectedTimeLabel}</strong>
                </div>
                <div className="summary-row">
                  <span>Duration</span>
                  <strong>15 mins</strong>
                </div>
                {timezone ? (
                  <div className="summary-row">
                    <span>Timezone</span>
                    <strong>{timezone}</strong>
                  </div>
                ) : null}
              </div>
            </div>
          </aside>

          <div className="booking-main">
            <section className="booking-panel date-selector">
              <h3>1. Choose a Date</h3>
              <div className="date-grid">
                {availableDates.map((date) => {
                  const dateObj = new Date(date);
                  const isSelected = date === selectedDate;
                  return (
                    <button
                      key={date}
                      className={`date-card ${isSelected ? 'active' : ''}`}
                      onClick={() => {
                        setSelectedDate(date);
                        setSelectedSlot(null);
                      }}
                    >
                      <span className="day-name">{dateObj.toLocaleDateString('en-US', { weekday: 'short' })}</span>
                      <span className="day-number">{dateObj.getDate()}</span>
                      <span className="month-name">{dateObj.toLocaleDateString('en-US', { month: 'short' })}</span>
                    </button>
                  );
                })}
              </div>
            </section>

            <section className="booking-panel time-selector">
              <div className="time-selector-header">
                <h3>2. Select a Time Slot</h3>
                <div className="timezone-picker">
                  <label htmlFor="booking-timezone">Timezone</label>
                  <select
                    id="booking-timezone"
                    value={timezone}
                    onChange={(e) => {
                      const nextTz = e.target.value;
                      setTimezone(nextTz);
                      setSelectedSlot(null);
                      fetchSlots(nextTz);
                    }}
                  >
                    {detectedTimezone && !COMMON_TIMEZONES.some((t) => t.value === detectedTimezone) ? (
                      <option value={detectedTimezone}>{detectedTimezone} (Local)</option>
                    ) : null}
                    {COMMON_TIMEZONES.map((tz) => (
                      <option key={tz.value} value={tz.value}>
                        {tz.label}
                      </option>
                    ))}
                  </select>
                </div>
              </div>
              {selectedDate && slotsData[selectedDate] ? (
                <div className="time-grid">
                  {slotsData[selectedDate].map((slot, index) => (
                    <button
                      key={index}
                      type="button"
                      className={`time-slot ${selectedSlot === slot ? 'active' : ''} ${slot.booked ? 'booked' : ''}`}
                      onClick={() => setSelectedSlot(slot)}
                    >
                      <span>{slot.time_label}</span>
                      {slot.booked ? <span className="slot-booked-tag">Booked</span> : null}
                    </button>
                  ))}
                </div>
              ) : (
                <p className="no-slots">No slots available for this date.</p>
              )}
            </section>

            <section className={`booking-panel form-section ${selectedSlot ? 'visible' : ''}`}>
              <h3>3. Your Details</h3>
              {(() => {
                const isBooked = Boolean(selectedSlot?.booked);
                let nextFree: { date: string; slot: Slot } | null = null;
                if (isBooked && selectedSlot) {
                  for (const date of availableDates) {
                    const found = (slotsData[date] || []).find(
                      (s) => !s.booked && new Date(s.start).getTime() > new Date(selectedSlot.start).getTime()
                    );
                    if (found) {
                      nextFree = { date, slot: found };
                      break;
                    }
                  }
                }
                const nextFreeLabel = nextFree
                  ? `${new Date(nextFree.date).toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric' })} at ${nextFree.slot.time_label}`
                  : null;

                return (
                  <div className="booking-form-wrapper">
                    {isBooked ? (
                      <div className="booked-overlay" role="status">
                        <p className="booked-overlay-title">We are sorry, this slot is already booked.</p>
                        <p className="booked-overlay-sub">
                          {nextFreeLabel
                            ? <>The next free slot is on <strong>{nextFreeLabel}</strong>.</>
                            : 'No upcoming free slots are available right now.'}
                        </p>
                        {nextFree ? (
                          <button
                            type="button"
                            className="booked-next-btn"
                            onClick={() => {
                              setSelectedDate(nextFree!.date);
                              setSelectedSlot(nextFree!.slot);
                            }}
                          >
                            Select Next Free Slot
                          </button>
                        ) : null}
                      </div>
                    ) : null}
                    <form onSubmit={handleBooking} className={`booking-form ${isBooked ? 'blurred' : ''}`}>
                <div className="form-row">
                  <input
                    type="text"
                    placeholder="First Name"
                    required
                    value={formData.first_name}
                    onChange={(e) => setFormData({ ...formData, first_name: e.target.value })}
                  />
                  <input
                    type="text"
                    placeholder="Last Name"
                    required
                    value={formData.last_name}
                    onChange={(e) => setFormData({ ...formData, last_name: e.target.value })}
                  />
                </div>
                <input
                  type="email"
                  placeholder="Email Address"
                  required
                  value={formData.email}
                  onChange={(e) => {
                    const email = e.target.value;
                    setFormData({ ...formData, email });
                    setEmailVerified(false);
                    setCodeSent(false);
                    setResendCooldown(0);
                    setVerificationCode('');
                    setVerificationError('');
                    setVerificationMessage('');
                  }}
                />

                {!emailVerified ? (
                  <div className="email-verify-card">
                    <div className="email-verify-top">
                      <p>Verify your email before booking.</p>
                      {!codeSent || resendCooldown === 0 ? (
                        <TurnstileWidget 
                          key={turnstileKey}
                          onSuccess={(token) => setTurnstileToken(token)}
                          onExpire={() => setTurnstileToken('')}
                          onError={() => setTurnstileToken('')}
                        />
                      ) : null}
                      {!codeSent ? (
                        <button
                          type="button"
                          className="inline-verify-btn"
                          onClick={sendVerificationCode}
                          disabled={codeSending || !turnstileToken}
                        >
                          {codeSending ? 'Sending...' : 'Send Code'}
                        </button>
                      ) : resendCooldown > 0 ? (
                        <span style={{ fontSize: '0.82rem', color: '#64748b', fontWeight: 600 }}>
                          Resend in {resendCooldown}s
                        </span>
                      ) : (
                        <button
                          type="button"
                          className="inline-verify-btn"
                          style={{ padding: '6px 12px', fontSize: '0.8rem' }}
                          onClick={sendVerificationCode}
                          disabled={codeSending || !turnstileToken}
                        >
                          {codeSending ? 'Sending...' : 'Resend Code'}
                        </button>
                      )}
                    </div>

                    {codeSent ? (
                      <div className="verify-code-row">
                        <input
                          type="text"
                          inputMode="numeric"
                          pattern="[0-9]*"
                          maxLength={6}
                          placeholder="Enter 6-digit code"
                          value={verificationCode}
                          onChange={(e) => setVerificationCode(e.target.value.replace(/\D/g, ''))}
                        />
                        <button
                          type="button"
                          className="inline-verify-btn"
                          onClick={verifyCode}
                          disabled={codeVerifying}
                        >
                          {codeVerifying ? 'Verifying...' : 'Verify'}
                        </button>
                      </div>
                    ) : null}
                  </div>
                ) : (
                  <div className="email-verified-badge">Email verified. You can continue.</div>
                )}

                <textarea
                  placeholder="Website URL or briefly describe the current state of your codebase"
                  rows={4}
                  required
                  value={formData.website_url}
                  onChange={(e) => setFormData({ ...formData, website_url: e.target.value })}
                ></textarea>
                <textarea
                  placeholder="Additional codebase notes (optional)"
                  rows={3}
                  value={formData.codebase_state}
                  onChange={(e) => setFormData({ ...formData, codebase_state: e.target.value })}
                ></textarea>

                {verificationMessage ? <p className="verify-message">{verificationMessage}</p> : null}
                {verificationError ? <p className="verify-error">{verificationError}</p> : null}

                <button type="submit" className="confirm-btn" disabled={submitting || !emailVerified || Boolean(selectedSlot?.booked)}>
                  {submitting ? 'Confirming...' : 'Confirm Strategy Session'}
                </button>
                <p className="form-note">You will receive a Google Calendar invite with a Meet link after successful verification.</p>
              </form>
                  </div>
                );
              })()}
            </section>
          </div>
        </div>
      </div>
    </div>
  );
};

export default BookingPage;

