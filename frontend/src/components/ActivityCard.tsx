import { ArrowUpRight, Clock3, Users } from 'lucide-react'
import { Link } from 'react-router-dom'
import type { Activity } from '../api/customer'
import { formatCurrency, formatType } from '../lib/format'

const defaultActivityImage = '/images/dahican-beach.jpg'

export function ActivityCard({ activity }: { activity: Activity }) {
  return (
    <article className="activity-card">
      <Link aria-label={`View ${activity.name}`} className="activity-card-image-link" to={`/activities/${activity.id}`}>
        <img
          alt=""
          className="activity-card-image"
          onError={(event) => {
            event.currentTarget.src = defaultActivityImage
          }}
          src={activity.image_url ?? defaultActivityImage}
        />
        <span className="activity-card-type">{formatType(activity.type)}</span>
      </Link>
      <div className="activity-card-content">
        <h3><Link to={`/activities/${activity.id}`}>{activity.name}</Link></h3>
        <p>{activity.description}</p>
        <div className="activity-card-badges">
          <span><Clock3 aria-hidden="true" size={14} /> {activity.duration_minutes} min</span>
          <span><Users aria-hidden="true" size={14} /> Up to {activity.max_participants}</span>
        </div>
        <div className="activity-card-bottom">
          <strong>{formatCurrency(activity.price)} <small>/ person</small></strong>
          <Link aria-label={`Book ${activity.name}`} className="activity-card-link" to={`/activities/${activity.id}`}>
            <ArrowUpRight aria-hidden="true" size={18} />
          </Link>
        </div>
      </div>
    </article>
  )
}
