import React from "react";
import { Link } from "react-router-dom";

const ServiceCard = ({ name, description, icon, link = "/layanan" }) => {
  return (
    <Link
      to={link}
      className="w-full bg-white border border-[#E5E0D8] hover:border-[#B8901F] rounded-xl p-5 shadow-sm hover:shadow-xl transition-all duration-300 ease-in-out hover:-translate-y-1 group flex flex-col justify-between active:scale-[0.98]"
    >
      <div className="space-y-4">
        {/* Icon */}
        <span className="material-symbols-outlined text-primary text-4xl group-hover:text-secondary transition-colors duration-300 block">
          {icon}
        </span>
        {/* Title */}
        <h3 className="text-lg font-bold text-primary group-hover:text-secondary transition-colors duration-300 leading-snug">
          {name}
        </h3>
        {/* Description */}
        <p className="text-xs md:text-sm text-neutral-dark/75 leading-relaxed">
          {description}
        </p>
      </div>
      {/* Arrow Icon */}
      <div className="mt-5 flex justify-start">
        <span className="material-symbols-outlined text-primary group-hover:text-secondary group-hover:translate-x-2 transition-all duration-300">
          arrow_forward
        </span>
      </div>
    </Link>
  );
};

export default ServiceCard;
