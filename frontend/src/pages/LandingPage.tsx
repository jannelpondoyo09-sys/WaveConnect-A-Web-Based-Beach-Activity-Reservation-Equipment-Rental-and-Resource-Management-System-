import { useQueries, useQuery } from '@tanstack/react-query'
import { ArrowDown, ArrowRight, Clock3, Compass, LifeBuoy, Waves } from 'lucide-react'
import { Link } from 'react-router-dom'
import { getActivities, getActivitySchedules, getEquipment } from '../api/customer'
import { ActivityCard } from '../components/ActivityCard'
import { ActivityCardSkeleton } from '../components/ActivityCardSkeleton'
import { EmptyState } from '../components/EmptyState'
import { QueryError } from '../components/QueryError'
import { Skeleton } from '../components/Skeleton'
import { StatusChip } from '../components/StatusChip'
import { formatCurrency, formatType, dateAfterDays } from '../lib/format'

const steps = [
  { number: '01', title: 'Choose your ocean day', description: 'Find an activity or the right gear for your time on the coast.' },
  { number: '02', title: 'Pick a time that fits', description: 'See open schedules and reserve your spot in a few taps.' },
  { number: '03', title: 'Meet us at Dahican', description: 'Arrive ready to explore. Your next story starts by the water.' },
]

const testimonials = [
  { quote: 'Catch your first wave with guidance from a local surf instructor.', name: 'Surfing', detail: 'Small-group lessons' },
  { quote: 'Find calm water and a new view along the Dahican coast.', name: 'Paddleboarding', detail: 'Guided coastal sessions' },
  { quote: 'Take a closer look at the water with a local snorkeling guide.', name: 'Snorkeling', detail: 'Explore the shoreline' },
]

const faqs = [
  { question: 'Where do activities start?', answer: 'Meet your instructor or guide at the Dahican beach location shown in your booking details.' },
  { question: 'Can I book equipment without an activity?', answer: 'Yes. Choose equipment, set a rental duration, and request it separately from an activity booking.' },
  { question: 'What if a time slot fills up?', answer: 'Availability is checked again when you confirm. If a slot fills, choose another time with open capacity.' },
]

export function LandingPage() {
  const tomorrow = dateAfterDays(1)
  const activitiesQuery = useQuery({
    queryKey: ['activities', 'featured'],
    queryFn: () => getActivities(),
  })
  const equipmentQuery = useQuery({
    queryKey: ['equipment'],
    queryFn: () => getEquipment(),
  })
  const activities = activitiesQuery.data?.items ?? []
  const availabilityQueries = useQueries({
    queries: activities.map((activity) => ({
      queryKey: ['activity-schedules', activity.id, tomorrow],
      queryFn: () => getActivitySchedules(activity.id, tomorrow),
      refetchInterval: 10000,
    })),
  })
  const availabilityError = availabilityQueries.find((query) => query.isError)
  const availabilityLoading = availabilityQueries.some((query) => query.isLoading)
  const openSlots = availabilityQueries.reduce(
    (count, query) => count + (query.data?.items.filter((schedule) => schedule.remaining_capacity > 0).length ?? 0),
    0,
  )
  const availableEquipment = equipmentQuery.data?.items.filter((item) => item.is_available) ?? []

  return (
    <div className="landing-page">
      <section aria-labelledby="landing-title" className="landing-hero">
        <img aria-hidden="true" alt="" className="landing-hero-image" src="/images/dahican-beach.webp" />
        <div className="landing-hero-content">
          <span className="hero-kicker"><Waves aria-hidden="true" size={15} /> Dahican, Mati City</span>
          <h1 id="landing-title">Spend Less Time Waiting. <em>Spend More Time Exploring.</em></h1>
          <p>Surf, paddle, snorkel, and make room for a little more ocean on your next trip.</p>
          <div className="landing-hero-actions">
            <Link className="button button-primary" to="/activities">
              <Compass aria-hidden="true" size={17} /> Book an Activity
            </Link>
            <Link className="button button-outline landing-secondary-cta" to="/equipment">
              <LifeBuoy aria-hidden="true" size={17} /> Rent Equipment
            </Link>
          </div>
          <div className="landing-hero-trust">
            <span><span aria-hidden="true" className="availability-dot" /> Local instructors</span>
            <span><span aria-hidden="true" className="availability-dot" /> Book in minutes</span>
          </div>
        </div>
        <a aria-label="Scroll to explore activities" className="hero-scroll" href="#explore">
          <ArrowDown aria-hidden="true" size={18} />
        </a>
        <svg aria-hidden="true" className="landing-wave-divider" preserveAspectRatio="none" viewBox="0 0 1440 90">
          <path d="M0 54c164-47 316-46 474-3 171 46 294 50 471 7 172-41 314-58 495-12v44H0z" />
        </svg>
      </section>

      <section aria-label="Live availability" className="availability-strip">
        <div className="availability-strip-inner">
          <div>
            <span className="availability-label"><span aria-hidden="true" className="availability-dot" /> Live availability</span>
            {activitiesQuery.isLoading || availabilityLoading ? <Skeleton height="1.25rem" width="12rem" /> : activitiesQuery.isError ? (
              <span>Availability is temporarily unavailable.</span>
            ) : availabilityError ? (
              <span>Could not refresh availability. <button className="availability-retry" onClick={() => availabilityQueries.forEach((query) => void query.refetch())} type="button">Retry</button></span>
            ) : (
              <strong>{openSlots ? `${openSlots} open sessions tomorrow` : 'Check upcoming sessions'}</strong>
            )}
          </div>
          <div className="availability-strip-meta">
            <span><Clock3 aria-hidden="true" size={16} /> Updated every 10 seconds</span>
            <Link to="/activities">Find a time <ArrowRight aria-hidden="true" size={15} /></Link>
          </div>
        </div>
      </section>

      <div className="landing-main">
        <section className="page-section landing-section" id="explore">
          <div className="section-heading">
            <div>
              <p className="eyebrow">Make today yours</p>
              <h2>Find your kind of ocean day</h2>
              <p>Small-group activities led by people who know these shores.</p>
            </div>
            <Link className="text-link section-heading-link" to="/activities">Explore all activities <ArrowRight aria-hidden="true" size={16} /></Link>
          </div>
          {activitiesQuery.isLoading ? (
            <div className="activity-grid" aria-label="Loading featured activities" aria-busy="true">
              {Array.from({ length: 3 }, (_, index) => <ActivityCardSkeleton key={index} />)}
            </div>
          ) : activitiesQuery.isError ? (
            <QueryError error={activitiesQuery.error} onRetry={() => void activitiesQuery.refetch()} />
          ) : activities.length === 0 ? (
            <EmptyState description="New experiences are on the way. Check back soon." title="No activities yet" />
          ) : (
            <div className="activity-grid">
              {activities.slice(0, 3).map((activity) => <ActivityCard activity={activity} key={activity.id} />)}
            </div>
          )}
        </section>

        <section aria-labelledby="how-title" className="how-section">
          <div className="how-section-inner">
            <div className="section-heading section-heading-centered">
              <div>
                <p className="eyebrow">Simple by the sea</p>
                <h2 id="how-title">Your ocean day, in three steps</h2>
              </div>
            </div>
            <div className="how-grid">
              {steps.map((step) => (
                <article className="how-card" key={step.number}>
                  <span>{step.number}</span>
                  <h3>{step.title}</h3>
                  <p>{step.description}</p>
                </article>
              ))}
            </div>
          </div>
        </section>

        <section className="page-section landing-section equipment-highlight-section">
          <div className="section-heading">
            <div>
              <p className="eyebrow">Gear up and go</p>
              <h2>Everything you need for the water</h2>
              <p>Reserve the right gear on its own or alongside your activity.</p>
            </div>
            <Link className="text-link section-heading-link" to="/equipment">Browse equipment <ArrowRight aria-hidden="true" size={16} /></Link>
          </div>
          {equipmentQuery.isLoading ? (
            <div aria-busy="true" className="equipment-highlight-grid">
              {Array.from({ length: 3 }, (_, index) => <EquipmentCardSkeleton key={index} />)}
            </div>
          ) : equipmentQuery.isError ? (
            <QueryError error={equipmentQuery.error} onRetry={() => void equipmentQuery.refetch()} />
          ) : availableEquipment.length === 0 ? (
            <EmptyState description="Check back soon for available gear." title="No equipment available right now" />
          ) : (
            <div className="equipment-highlight-grid">
              {availableEquipment.slice(0, 3).map((item) => (
                <article className="equipment-highlight-card" key={item.id}>
                  <span aria-hidden="true" className="equipment-highlight-icon"><LifeBuoy size={22} /></span>
                  <div>
                    <StatusChip status="available" />
                    <h3>{item.name}</h3>
                    <p>{formatType(item.category)} · {formatCurrency(item.rental_price)} / day</p>
                  </div>
                </article>
              ))}
            </div>
          )}
        </section>

        <section aria-labelledby="stories-title" className="page-section landing-section testimonial-section">
          <div className="section-heading section-heading-centered">
            <div>
              <p className="eyebrow">Experience highlights</p>
              <h2 id="stories-title">Good days start by the water</h2>
            </div>
          </div>
          <div className="testimonial-grid">
            {testimonials.map((testimonial) => (
              <figure className="testimonial-card" key={testimonial.name}>
                <div className="testimonial-stars">{testimonial.detail}</div>
                <blockquote>“{testimonial.quote}”</blockquote>
                <figcaption><strong>{testimonial.name}</strong><span>{testimonial.detail}</span></figcaption>
              </figure>
            ))}
          </div>
        </section>

        <section aria-labelledby="faq-title" className="faq-section">
          <div className="faq-inner">
            <div className="section-heading section-heading-centered">
              <div>
                <p className="eyebrow">A few helpful things</p>
                <h2 id="faq-title">Before you dive in</h2>
              </div>
            </div>
            <div className="faq-list">
              {faqs.map((faq) => (
                <details key={faq.question}>
                  <summary>{faq.question}</summary>
                  <p>{faq.answer}</p>
                </details>
              ))}
            </div>
          </div>
        </section>
      </div>
    </div>
  )
}

function EquipmentCardSkeleton() {
  return (
    <div className="equipment-highlight-card" aria-hidden="true">
      <Skeleton height="2.75rem" width="2.75rem" rounded />
      <Skeleton height="1rem" width="65%" />
    </div>
  )
}
